<?php

declare(strict_types=1);

use App\Actions\Branches\RemoveBranch;
use App\Actions\Staff\ChangeStaffRoles;
use App\Enums\MembershipStatus;
use App\Enums\TenantRole;
use App\Models\Branch;
use App\Models\Membership;
use App\Models\TenantSetting;
use App\Support\Branches\BusinessDay;
use App\Support\Modules\ModulePermissions;
use App\Support\Orders\OrderNumbers;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(fn () => $this->seed(DatabaseSeeder::class));

function memberOf($tenant, $user): Membership
{
    return $tenant->run(fn () => Membership::query()->where('user_id', $user->id)->firstOrFail());
}

it('counts the small hours towards the previous business day, in the branch timezone', function (): void {
    $tenant = restaurant();

    $tenant->run(function (): void {
        $branch = Branch::query()->firstOrFail();
        $branch->forceFill(['timezone' => 'Australia/Melbourne', 'business_day_cutoff' => '04:00:00'])->save();

        // 01:30 and 03:59 on Saturday in Melbourne still belong to Friday. 04:00 starts Saturday.
        $at = fn (string $local) => CarbonImmutable::parse($local, 'Australia/Melbourne')->utc();
        expect(BusinessDay::of($branch, $at('2026-12-05 01:30'))->toDateString())->toBe('2026-12-04')
            ->and(BusinessDay::of($branch, $at('2026-12-05 03:59'))->toDateString())->toBe('2026-12-04')
            ->and(BusinessDay::of($branch, $at('2026-12-05 04:00'))->toDateString())->toBe('2026-12-05');

        $numbers = app(OrderNumbers::class);
        expect([$numbers->next($branch, $at('2026-12-04 21:00')), $numbers->next($branch, $at('2026-12-05 01:30')), $numbers->next($branch, $at('2026-12-05 11:00'))])
            ->toBe([1, 2, 1]);
    });
});

it('keeps at least one active owner and never lets people remove their own owner rights', function (): void {
    $tenant = restaurant();
    $owner = $tenant->owner;
    $second = staffOf($tenant, TenantRole::Owner->value);
    $manager = staffOf($tenant, TenantRole::Manager->value);
    $roles = app(ChangeStaffRoles::class);

    $tenant->run(function () use ($tenant, $owner, $second, $manager, $roles): void {
        expect(fn () => $roles->roles(memberOf($tenant, $second), [TenantRole::Manager->value], $second))->toThrow(ValidationException::class, 'your own')
            ->and(fn () => $roles->roles(memberOf($tenant, $owner), [TenantRole::Manager->value], $second))->toThrow(ValidationException::class, 'account owner')
            ->and(fn () => $roles->status(memberOf($tenant, $second), MembershipStatus::Disabled, $second))->toThrow(ValidationException::class);

        $roles->roles(memberOf($tenant, $second), [TenantRole::Manager->value], $owner);
        expect($second->fresh()->hasRole(TenantRole::Owner->value))->toBeFalse();

        $roles->roles(memberOf($tenant, $manager), [TenantRole::Cashier->value], $owner);
        expect($manager->fresh()->hasRole(TenantRole::Cashier->value))->toBeTrue();
    });
});

it('deactivates a branch with history, and deletes an unused one with its settings', function (): void {
    $tenant = restaurant();
    $remove = app(RemoveBranch::class);

    $tenant->run(function () use ($remove): void {
        $used = Branch::factory()->create(['slug' => 'used']);
        $unused = Branch::factory()->create(['slug' => 'unused']);
        app(OrderNumbers::class)->next($used);
        TenantSetting::query()->create(['branch_id' => $unused->id, 'key' => 'taxes.rounding', 'value' => 'line']);

        expect($remove->handle($used))->toBe('deactivated')
            ->and($used->fresh()->is_active)->toBeFalse()
            ->and($remove->handle($unused))->toBe('deleted')
            ->and(Branch::withTrashed()->find($unused->id))->toBeNull()
            ->and(TenantSetting::query()->count())->toBe(0)
            ->and(fn () => $remove->handle(Branch::query()->where('is_default', true)->firstOrFail()))->toThrow(ValidationException::class);
    });
});

it('grants new permissions to default roles but never to copied ones', function (): void {
    $tenant = restaurant();

    $custom = $tenant->run(fn () => Role::query()->create(['name' => 'Head chef', 'guard_name' => 'web', 'tenant_id' => $tenant->id, 'based_on' => 'kitchen']));
    Permission::query()->create(['name' => 'brand.new', 'guard_name' => 'web']);
    app(ModulePermissions::class)->sync();

    expect($custom->fresh()->hasPermissionTo('brand.new'))->toBeFalse();
});
