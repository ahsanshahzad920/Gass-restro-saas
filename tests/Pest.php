<?php

declare(strict_types=1);

use App\Actions\Tenants\CreateTenant;
use App\Enums\MembershipStatus;
use App\Enums\TenantStatus;
use App\Models\Customer;
use App\Models\Membership;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Filament\Facades\Filament;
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
    $this->seed(DatabaseSeeder::class);
})->in('Feature/Access', 'Feature/Domains', 'Feature/Tenants', 'Feature/Restaurant');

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
