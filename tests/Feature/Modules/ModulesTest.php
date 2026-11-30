<?php

declare(strict_types=1);

use App\Enums\ReasonType;
use App\Enums\SubscriptionStatus;
use App\Enums\TenantRole;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Models\Reason;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Support\Modules\ModuleException;
use App\Support\Modules\ModuleNavigation;
use App\Support\Modules\ModuleRegistry;
use App\Support\Modules\SkipWhenModuleDisabled;
use App\Support\Modules\TenantModules;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    app()->instance(ModuleRegistry::class, new ModuleRegistry([app_path('Modules'), base_path('tests/Fixtures/Modules')]));
    $this->withoutVite();
    $this->seed(DatabaseSeeder::class);

    Route::middleware(['tenant', 'module:alpha'])->get('/alpha-test', fn () => 'reasons: '.Reason::query()->count())->name('test.alpha');
    Route::getRoutes()->refreshNameLookups();
});

/** @param array<string, bool> $features */
function planWith(Tenant $tenant, array $features, SubscriptionStatus $status = SubscriptionStatus::Active): Subscription
{
    $price = PlanPrice::factory()->for(Plan::factory()->state(['features' => $features]))->create();

    $subscription = $tenant->run(fn () => Subscription::factory()->create(['plan_price_id' => $price->id, 'status' => $status]));
    app(TenantModules::class)->forget();

    return $subscription;
}

/** @param array<string, string> $manifests key => PHP source */
function registryFrom(array $manifests): ModuleRegistry
{
    $root = sys_get_temp_dir().'/dinein-modules-'.bin2hex(random_bytes(4));

    foreach ($manifests as $key => $source) {
        mkdir("{$root}/{$key}", recursive: true);
        file_put_contents("{$root}/{$key}/module.php", "<?php return {$source};");
    }

    return new ModuleRegistry([$root]);
}

it('orders modules so dependencies come first', function (): void {
    $keys = array_keys(app(ModuleRegistry::class)->all());

    expect(array_search('core', $keys, true))->toBeLessThan(array_search('alpha', $keys, true))
        ->and(array_search('alpha', $keys, true))->toBeLessThan(array_search('beta', $keys, true));
});

it('refuses missing dependencies, loops and duplicate keys', function (array $manifests, string $message): void {
    expect(fn () => registryFrom($manifests)->all())->toThrow(ModuleException::class, $message);
})->with([
    'missing' => [['a' => "['key' => 'a', 'requires' => ['nope']]"], 'which does not exist'],
    'loop' => [['a' => "['key' => 'a', 'requires' => ['b']]", 'b' => "['key' => 'b', 'requires' => ['a']]"], 'loop'],
    'duplicate' => [['a' => "['key' => 'same']", 'b' => "['key' => 'same']"], 'Two modules'],
    'core needs optional' => [['a' => "['key' => 'a', 'core' => true, 'requires' => ['b']]", 'b' => "['key' => 'b']"], 'cannot need'],
]);

it('creates crud and custom permissions and grants them to default roles', function (): void {
    $role = fn (TenantRole $role) => Role::query()->where('name', $role->value)->whereNull('tenant_id')->firstOrFail();

    expect($role(TenantRole::Owner)->hasPermissionTo('widgets.restore'))->toBeTrue()
        ->and($role(TenantRole::Manager)->hasPermissionTo('widgets.polish'))->toBeTrue()
        ->and($role(TenantRole::Manager)->hasPermissionTo('reasons.create'))->toBeTrue()
        ->and($role(TenantRole::Cashier)->hasPermissionTo('widgets.viewAny'))->toBeTrue()
        ->and($role(TenantRole::Cashier)->hasPermissionTo('widgets.create'))->toBeFalse()
        ->and($role(TenantRole::Accountant)->hasPermissionTo('reports.view'))->toBeTrue();
});

it('turns on only core modules without a plan', function (): void {
    $tenant = restaurant();

    expect(app(TenantModules::class)->enabledKeys($tenant))->toBe(['core']);
});

it('needs the plan, the owner and every dependency for a module to be on', function (): void {
    $tenant = restaurant();
    $modules = app(TenantModules::class);

    planWith($tenant, ['module.beta' => true]);
    expect($modules->enabled($tenant, 'beta'))->toBeFalse('beta needs alpha, which the plan lacks');

    $tenant->run(fn () => Subscription::query()->update(['status' => SubscriptionStatus::Expired]));
    planWith($tenant, ['module.alpha' => true, 'module.beta' => true]);
    expect($modules->enabledKeys($tenant))->toBe(['core', 'alpha', 'beta']);

    $modules->toggle($tenant, 'alpha', false);
    expect($modules->enabledKeys($tenant))->toBe(['core']);

    expect(fn () => $modules->toggle($tenant, 'core', false))->toThrow(ModuleException::class);
});

it('keeps data when a module is switched off or the plan shrinks, and shows it again later', function (): void {
    $tenant = restaurant();
    $subscription = planWith($tenant, ['module.alpha' => true]);
    $tenant->run(fn () => Reason::query()->create(['type' => ReasonType::Cancel, 'label' => ['en' => 'Guest left']]));
    $modules = app(TenantModules::class);

    $this->get(site($tenant, '/alpha-test'))->assertOk()->assertSee('reasons: 1');

    $modules->toggle($tenant, 'alpha', false);
    $this->get(site($tenant, '/alpha-test'))->assertNotFound();

    $modules->toggle($tenant, 'alpha', true);
    $this->get(site($tenant, '/alpha-test'))->assertOk()->assertSee('reasons: 1');

    $tenant->run(fn () => $subscription->forceFill(['status' => SubscriptionStatus::Expired])->save());
    $modules->forget();
    $this->get(site($tenant, '/alpha-test'))->assertNotFound();
    expect($tenant->run(fn () => Reason::query()->count()))->toBe(1);

    planWith($tenant, ['module.alpha' => true]);
    $this->get(site($tenant, '/alpha-test'))->assertOk()->assertSee('reasons: 1');
});

it('keeps one restaurant\'s choice away from another', function (): void {
    $a = restaurant('first-place');
    $b = restaurant('second-place');
    planWith($a, ['module.alpha' => true]);
    planWith($b, ['module.alpha' => true]);

    app(TenantModules::class)->toggle($a, 'alpha', false);

    $this->get(site($a, '/alpha-test'))->assertNotFound();
    $this->get(site($b, '/alpha-test'))->assertOk();
});

it('drops queued work for a module that is off, and without a restaurant', function (): void {
    $tenant = restaurant();
    $ran = 0;
    $run = function () use (&$ran): void {
        (new SkipWhenModuleDisabled('alpha'))->handle(new stdClass, function () use (&$ran) {
            $ran++;
        });
    };

    $run();
    $tenant->run($run);
    planWith($tenant, ['module.alpha' => true]);
    $tenant->run($run);

    expect($ran)->toBe(1);
});

it('builds navigation only from modules that are on, for people allowed to see them', function (): void {
    $tenant = restaurant();
    $cashier = staffOf($tenant, TenantRole::Kitchen->value);
    $nav = fn ($user) => $tenant->run(fn () => app(ModuleNavigation::class)->for('hub', $tenant, $user));

    expect($nav($tenant->owner))->toBe([]);

    planWith($tenant, ['module.alpha' => true]);
    expect($nav($tenant->owner)['Alpha'][0]['label'])->toBe('Widgets')
        ->and($nav($cashier))->toBe([]);
});
