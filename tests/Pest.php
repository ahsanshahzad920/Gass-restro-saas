<?php

declare(strict_types=1);

use App\Actions\Tenants\CreateTenant;
use App\Enums\MembershipStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\TenantStatus;
use App\Models\Customer;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Modules\ModuleRegistry;
use App\Support\Modules\TenantModules;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Laravel\Fortify\Fortify;
use Pest\TestSuite;
use PragmaRX\Google2FA\Google2FA;
use Stancl\Tenancy\Tenancy;
use Tests\Support\Browser;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature');

pest()->beforeEach(function (): void {
    $this->withoutVite();
})->in('Feature/Access', 'Feature/Domains', 'Feature/Tenants', 'Feature/Restaurant', 'Feature/Website', 'Feature/Payments');

afterEach(function (): void {
    if (function_exists('tenancy') && app()->bound(Tenancy::class)) {
        tenancy()->end();
    }
})->in('Feature');

function central(string $path = ''): string
{
    return 'http://'.config('dinein.central_domain').'/'.ltrim($path, '/');
}

function site(Tenant $tenant, string $path = ''): string
{
    return 'http://'.$tenant->subdomain().'/'.ltrim($path, '/');
}

function browser(): Browser
{
    return new Browser(TestSuite::getInstance()->test);
}

/** A complete restaurant, created the way signup does it. */
function restaurant(string $slug = 'saffron-table', TenantStatus $status = TenantStatus::Active, ?User $owner = null): Tenant
{
    $owner ??= User::factory()->withTwoFactor()->create();
    $tenant = app(CreateTenant::class)->handle($owner, str($slug)->headline()->toString(), $slug);
    $tenant->forceFill(['status' => $status])->save();

    return $tenant->refresh();
}

function staffOf(Tenant $tenant, string $role, ?User $user = null): User
{
    $user ??= User::factory()->create();
    $tenant->run(function () use ($user, $role): void {
        (new Membership)->forceFill(['user_id' => $user->id, 'status' => MembershipStatus::Active])->save();
        $user->assignRole($role);
    });

    return $user->unsetRelation('roles');
}

function customerOf(Tenant $tenant, string $email = 'diner@example.com'): Customer
{
    return $tenant->run(fn () => Customer::factory()->create(['email' => $email, 'password' => 'long-password-1']));
}

function otp(User $user): string
{
    return app(Google2FA::class)->getCurrentOtp(Fortify::currentEncrypter()->decrypt($user->two_factor_secret));
}

/**
 * Tables whose rows always belong to exactly one tenant.
 *
 * @return list<string>
 */
function tenantOwnedTables(): array
{
    $tables = Schema::getTableListing(schema: (string) config('database.connections.mysql.database'), schemaQualified: false);

    return array_values(array_filter($tables, function (string $table): bool {
        // spatie/permission scopes its own tables by team.
        if (in_array($table, ['roles', 'model_has_roles', 'model_has_permissions'], true)) {
            return false;
        }

        foreach (Schema::getColumns($table) as $column) {
            if ($column['name'] === 'tenant_id') {
                return ! $column['nullable'];
            }
        }

        return false;
    }));
}

/** Act inside the restaurant panel, as Filament and our tenancy would for a real request. */
function inPanel(Tenant $tenant, ?User $user = null): User
{
    $user ??= $tenant->owner;
    test()->actingAs($user);
    Filament::setCurrentPanel('restaurant');
    Filament::setTenant($tenant);
    tenancy()->initialize($tenant);

    return $user->unsetRelation('roles');
}

function membership(Tenant $tenant, User $user): Membership
{
    return $tenant->run(fn () => Membership::query()->where('user_id', $user->id)->firstOrFail());
}

/** A staff user with a role, created without tripping the plan's staff-count limit (test scaffolding). */
function hrStaff(Tenant $tenant, string $role, ?int $branchId = null): User
{
    $user = User::factory()->create();
    $tenant->run(function () use ($user, $role, $branchId): void {
        $m = new Membership;
        $m->forceFill(['user_id' => $user->id, 'status' => MembershipStatus::Active, 'branch_id' => $branchId])->saveQuietly();
        $user->assignRole($role);
    });

    return $user->unsetRelation('roles');
}

/** Gives a restaurant a plan with every module on. */
function withAllModules(Tenant $tenant): Tenant
{
    $features = [];
    foreach (app(ModuleRegistry::class)->all() as $module) {
        if ($module->feature !== null) {
            $features[$module->feature] = true;
        }
    }
    $price = PlanPrice::factory()->for(Plan::factory()->state(['features' => $features]))->create();
    $tenant->run(fn () => Subscription::factory()->create(['plan_price_id' => $price->id, 'status' => SubscriptionStatus::Active]));
    app(TenantModules::class)->forget();

    return $tenant;
}

/**
 * The per-module smoke test: the owner opens every screen, another restaurant's owner gets 404,
 * and records of another restaurant never show in this restaurant's tables.
 *
 * @param  list<string>  $screens  paths under /manage/{restaurant}/
 * @param  array<class-string, list<Model>>  $foreign  Livewire page => records of another restaurant
 */
function moduleSmoke(Tenant $tenant, Tenant $other, array $screens, array $foreign = []): void
{
    foreach ($screens as $screen) {
        test()->actingAs($tenant->owner)->get(central("manage/{$tenant->slug}/{$screen}"))->assertOk();
        test()->actingAs($other->owner)->get(central("manage/{$tenant->slug}/{$screen}"))->assertNotFound();
    }

    inPanel($tenant);
    foreach ($foreign as $page => $records) {
        Livewire\Livewire::test($page)->assertCanNotSeeTableRecords($records);
    }
    tenancy()->end();
}
