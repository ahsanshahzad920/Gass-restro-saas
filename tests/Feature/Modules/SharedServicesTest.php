<?php

declare(strict_types=1);

use App\Actions\Staff\PosPin;
use App\Enums\TenantRole;
use App\Models\Activity;
use App\Models\Branch;
use App\Models\Membership;
use App\Support\Branches\BranchAccess;
use App\Support\Branches\CurrentBranch;
use App\Support\Modules\ModuleRegistry;
use App\Support\Orders\OrderNumbers;
use App\Support\Settings\TenantSettings;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function (): void {
    app()->instance(ModuleRegistry::class, new ModuleRegistry([app_path('Modules'), base_path('tests/Fixtures/Modules')]));
    $this->seed(DatabaseSeeder::class);
});

function membershipOf($tenant, $user): Membership
{
    return $tenant->run(fn () => Membership::query()->where('user_id', $user->id)->firstOrFail());
}

describe('POS PIN', function (): void {
    it('accepts 4 to 6 digits, and never says a PIN is taken', function (): void {
        $tenant = restaurant();
        $pin = app(PosPin::class);
        $cashier = staffOf($tenant, TenantRole::Cashier->value);

        $tenant->run(function () use ($tenant, $pin, $cashier): void {
            $pin->set(membershipOf($tenant, $tenant->owner), '4821');
            $pin->set(membershipOf($tenant, $cashier), '4821');

            expect(membershipOf($tenant, $cashier)->pos_pin)->not->toBe(membershipOf($tenant, $tenant->owner)->pos_pin)->not->toContain('4821')
                ->and($pin->check(membershipOf($tenant, $cashier), '4821'))->toBeTrue()
                ->and(fn () => $pin->set(membershipOf($tenant, $cashier), '12a4'))->toThrow(ValidationException::class);
        });
    });

    it('locks after five wrong tries, and a manager unlocks it with a log entry', function (): void {
        $tenant = restaurant();
        $pin = app(PosPin::class);
        $cashier = staffOf($tenant, TenantRole::Cashier->value);
        $manager = staffOf($tenant, TenantRole::Manager->value);
        $membership = membershipOf($tenant, $cashier);

        $tenant->run(function () use ($pin, $membership, $cashier, $manager): void {
            $pin->set($membership, '1357');

            foreach (range(1, 5) as $try) {
                expect($pin->check($membership, '0000'))->toBeFalse();
            }

            expect(fn () => $pin->check($membership, '1357'))->toThrow(ValidationException::class);
            expect(fn () => $pin->unlock($membership, $cashier))->toThrow(AuthorizationException::class);

            $pin->unlock($membership, $manager);
            expect($pin->check($membership, '1357'))->toBeTrue();
        });

        $log = Activity::query()->where('event', 'pos_pin.unlocked')->sole();
        expect($log->causer_id)->toBe($manager->id)->and($log->tenant_id)->toBe($tenant->id);
    });

    it('lifts the lock by itself after five minutes', function (): void {
        $tenant = restaurant();
        $pin = app(PosPin::class);
        $membership = membershipOf($tenant, $tenant->owner);

        $tenant->run(function () use ($pin, $membership): void {
            $pin->set($membership, '2468');
            foreach (range(1, 5) as $try) {
                $pin->check($membership, '1111');
            }

            $this->travel(6)->minutes();
            expect($pin->check($membership, '2468'))->toBeTrue();
        });
    });
});

describe('branches', function (): void {
    it('gives owners every branch, and limits others to their list or the default', function (): void {
        $tenant = restaurant();
        $waiter = staffOf($tenant, TenantRole::Waiter->value);

        $tenant->run(function () use ($tenant, $waiter): void {
            $second = Branch::factory()->create(['name' => 'Harbour', 'slug' => 'harbour']);
            $access = app(BranchAccess::class);

            expect($access->for($tenant->owner))->toHaveCount(2)
                ->and($access->for($waiter)->pluck('slug')->all())->toBe(['main']);

            $access->limit(membershipOf($tenant, $waiter), [$second->id]);
            expect($access->for($waiter)->pluck('slug')->all())->toBe(['harbour']);

            $current = app(CurrentBranch::class);
            expect($current->get($waiter)?->id)->toBe($second->id);
            expect(fn () => $current->switch($waiter, Branch::query()->where('slug', 'main')->firstOrFail()))->toThrow(HttpException::class);
        });
    });

    it('does not accept a branch of another restaurant', function (): void {
        $a = restaurant('first-place');
        $b = restaurant('second-place');
        $waiter = staffOf($a, TenantRole::Waiter->value);
        $foreign = $b->run(fn () => Branch::query()->firstOrFail());

        $a->run(function () use ($a, $waiter, $foreign): void {
            app(BranchAccess::class)->limit(membershipOf($a, $waiter), [$foreign->id]);
            expect(membershipOf($a, $waiter)->branches()->count())->toBe(0);
        });
    });
});

describe('settings', function (): void {
    it('reads branch, then restaurant, then the default', function (): void {
        $tenant = restaurant();
        $settings = app(TenantSettings::class);

        $tenant->run(function () use ($settings): void {
            $branch = Branch::query()->firstOrFail();
            expect($settings->get('alpha.delay', $branch))->toBe(15);

            $settings->set('alpha.delay', 20);
            expect($settings->get('alpha.delay', $branch))->toBe(20);

            $settings->set('alpha.delay', 25, $branch);
            $settings->set('alpha.delay', 30, $branch);
            expect($settings->get('alpha.delay', $branch))->toBe(30)->and($settings->get('alpha.delay'))->toBe(20);

            $settings->reset('alpha.delay', $branch);
            expect($settings->get('alpha.delay', $branch))->toBe(20);
        });
    });

    it('checks types, limits and scope', function (mixed $key, mixed $value, bool $branch): void {
        $tenant = restaurant();

        $tenant->run(fn () => expect(fn () => app(TenantSettings::class)->set($key, $value, $branch ? Branch::query()->firstOrFail() : null))
            ->toThrow(Exception::class));
    })->with([
        'too high' => ['alpha.delay', 500, false],
        'wrong type' => ['alpha.delay', '15', false],
        'unknown option' => ['taxes.rounding', 'banker', false],
        'restaurant-only at a branch' => ['taxes.inclusive', true, true],
        'unknown key' => ['nope', 1, false],
    ]);

    it('keeps settings inside their restaurant', function (): void {
        $a = restaurant('first-place');
        $b = restaurant('second-place');
        $settings = app(TenantSettings::class);

        $a->run(fn () => $settings->set('taxes.inclusive', true));

        expect($b->run(fn () => $settings->get('taxes.inclusive')))->toBeFalse()
            ->and($a->run(fn () => $settings->get('taxes.inclusive')))->toBeTrue();
    });
});

describe('order numbers', function (): void {
    it('counts per branch and per day, and makes unique references', function (): void {
        $tenant = restaurant();
        $numbers = app(OrderNumbers::class);
        $today = CarbonImmutable::parse('2026-12-01');

        $tenant->run(function () use ($numbers, $today): void {
            $main = Branch::query()->firstOrFail();
            $second = Branch::factory()->create(['slug' => 'harbour']);

            expect([$numbers->next($main, $today), $numbers->next($main, $today), $numbers->next($second, $today), $numbers->next($main, $today->addDay())])
                ->toBe([1, 2, 1, 1]);
        });

        $references = collect(range(1, 500))->map(fn () => $numbers->reference());
        expect($references->unique())->toHaveCount(500)
            ->and($references->first())->toMatch('/^ORD-[0-9A-HJKMNP-TV-Z]{10}$/');
    });
});
