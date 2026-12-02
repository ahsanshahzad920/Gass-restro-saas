<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MembershipStatus;
use App\Models\Concerns\HasPublicUlid;
use App\Models\Scopes\TenantScope;
use App\Notifications\PlatformResetPassword;
use App\Notifications\PlatformVerifyEmail;
use App\Support\Platform\PermissionRegistry;
use App\Support\Settings\PlatformSettings;
use App\Support\Tenancy\Impersonation;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Filament\Facades\Filament;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasTenants;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property array<string, mixed>|null $preferences
 * @property string|null $invite_token
 * @property CarbonImmutable|null $invited_at
 * @property CarbonImmutable|null $invite_accepted_at
 * @property CarbonImmutable|null $locked_until
 * @property bool $must_change_password
 *
 * Platform login: super admins, restaurant owners and staff. People ordering food are Customers.
 */
class User extends Authenticatable implements FilamentUser, HasTenants, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasPublicUlid, HasRoles, Notifiable, TwoFactorAuthenticatable;

    /** Permission "team" used for platform-wide roles. No tenant ever has this id. */
    public const int PLATFORM_TEAM = 0;

    public const string SUPER_ADMIN = 'super-admin';

    protected string $guard_name = 'web';

    protected $fillable = ['name', 'email', 'phone', 'password', 'locale', 'timezone', 'preferences'];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'];

    /** Known on a new instance too, so a user created in this request can be checked at once. */
    protected $attributes = [
        'locale' => 'en', 'timezone' => 'UTC', 'email_verified_at' => null, 'deactivated_at' => null,
        'two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null,
        'must_enrol_two_factor' => false, 'session_version' => 1,
        'invite_token' => null, 'invited_at' => null, 'invite_accepted_at' => null, 'locked_until' => null, 'must_change_password' => false, 'is_test' => false,
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'last_login_at' => 'datetime',
            'deactivated_at' => 'datetime',
            'must_enrol_two_factor' => 'boolean',
            'session_version' => 'integer',
            'invited_at' => 'datetime',
            'invite_accepted_at' => 'datetime',
            'locked_until' => 'datetime',
            'must_change_password' => 'boolean',
            'preferences' => 'array',
            'password' => 'hashed',
        ];
    }

    /** @return HasMany<Tenant, $this> */
    public function ownedTenants(): HasMany
    {
        return $this->hasMany(Tenant::class, 'owner_id');
    }

    /**
     * @property array<string, mixed>|null $preferences
     * @property string|null $invite_token
     * @property CarbonImmutable|null $invited_at
     * @property CarbonImmutable|null $invite_accepted_at
     * @property CarbonImmutable|null $locked_until
     * @property bool $must_change_password
     *
     * Every restaurant this person works at. Deliberately unscoped: it powers the restaurant
     * switcher, which runs before a tenant is chosen, and is already limited to this user.
     *
     * @return HasMany<Membership, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class)->withoutGlobalScope(TenantScope::class);
    }

    /**
     * @property array<string, mixed>|null $preferences
     * @property string|null $invite_token
     * @property CarbonImmutable|null $invited_at
     * @property CarbonImmutable|null $invite_accepted_at
     * @property CarbonImmutable|null $locked_until
     * @property bool $must_change_password
     *
     * Platform roles only, whatever restaurant is active.
     *
     * @return MorphToMany<Role, $this>
     */
    public function platformRoles(): MorphToMany
    {
        return $this->morphToMany(Role::class, 'model', 'model_has_roles', 'model_id', 'role_id')
            ->wherePivot('tenant_id', self::PLATFORM_TEAM)
            ->where('roles.tenant_id', self::PLATFORM_TEAM);
    }

    /** @return Builder<self> */
    public static function superAdmins(): Builder
    {
        return self::query()
            ->whereNull('deactivated_at')
            ->whereHas('platformRoles', fn (Builder $role) => $role->where('roles.name', self::SUPER_ADMIN));
    }

    public function isSuperAdmin(): bool
    {
        return $this->deactivated_at === null
            && $this->platformRoles()->where('roles.name', self::SUPER_ADMIN)->exists();
    }

    public function makeSuperAdmin(): void
    {
        $this->setPlatformRole(self::SUPER_ADMIN);
    }

    /** System platform roles (seeded). More roles can be created on Platform › Roles; all live on team 0. */
    public const array PLATFORM_ROLES = [self::SUPER_ADMIN => 'Super admin', 'finance' => 'Finance', 'support' => 'Support', 'content-editor' => 'Content editor', 'auditor' => 'Read-only auditor'];

    /** The first platform role of the person (any role on the platform team), or null for restaurant users. */
    public function platformRole(): ?string
    {
        if ($this->deactivated_at !== null) {
            return null;
        }

        /** @var string|null */
        return $this->platformRoles()->value('roles.name');
    }

    /** A Platform permission key such as "payments.refund" (see PermissionRegistry). */
    public function canPlatform(string $permission): bool
    {
        return $this->can(PermissionRegistry::db($permission));
    }

    /** Replace the person's platform role (null removes it). */
    public function setPlatformRole(?string $role): void
    {
        $registrar = app(PermissionRegistrar::class);
        $team = $registrar->getPermissionsTeamId();

        try {
            $registrar->setPermissionsTeamId(self::PLATFORM_TEAM);
            $this->unsetRelation('roles');
            foreach (array_keys(self::PLATFORM_ROLES) as $name) {
                if ($name !== $role && $this->platformRoles()->where('roles.name', $name)->exists()) {
                    $this->removeRole($name);
                }
            }
            if ($role !== null) {
                $this->unsetRelation('roles')->assignRole($role);
            }
        } finally {
            $registrar->setPermissionsTeamId($team);
            $this->unsetRelation('roles');
        }
    }

    /** Mandatory for super admins, owners and after a reset. Staff follow the setting of their restaurants. */
    /**
     * @property array<string, mixed>|null $preferences
     * @property string|null $invite_token
     * @property CarbonImmutable|null $invited_at
     * @property CarbonImmutable|null $invite_accepted_at
     * @property CarbonImmutable|null $locked_until
     * @property bool $must_change_password
     *
     * In-app notifications for the restaurant in context only.
     *
     * @return MorphMany<DatabaseNotification, $this>
     */
    public function notifications(): MorphMany
    {
        $tenant = tenant()?->getTenantKey();

        return $this->morphMany(DatabaseNotification::class, 'notifiable')
            ->when($tenant, fn ($query) => $query->where('tenant_id', $tenant), fn ($query) => $query->whereNull('tenant_id'))
            ->latest();
    }

    /** The styleguide panel has its own access middleware. */
    public function canAccessPanel(Panel $panel): bool
    {
        if ($panel->getId() === 'platform') {
            return $this->platformRole() !== null;
        }

        return $panel->getId() === 'styleguide' || $this->memberships()->where('status', MembershipStatus::Active)->exists();
    }

    /** @return Collection<int, Model> */
    public function getTenants(Panel $panel): Collection
    {
        $impersonation = app(Impersonation::class);

        return Tenant::query()
            ->whereIn('id', $this->memberships()->where('status', MembershipStatus::Active)->select('tenant_id'))
            ->when($impersonation->active(), fn (Builder $query) => $query->whereKey($impersonation->tenantId()))
            ->orderBy('name')
            ->get()
            ->toBase();
    }

    public function canAccessTenant(Model $tenant): bool
    {
        return $tenant instanceof Tenant && $this->getTenants(Filament::getCurrentOrDefaultPanel())->contains('id', $tenant->id);
    }

    /** Local/dev switch (DINEIN_DISABLE_2FA): no two-factor setup and no challenge for anyone. Never in production. */
    public static function twoFactorBypassed(): bool
    {
        return (bool) config('dinein.two_factor_disabled', false) && ! app()->isProduction();
    }

    public function requiresTwoFactor(): bool
    {
        if (self::twoFactorBypassed()) {
            return false;
        }

        return $this->must_enrol_two_factor
            || ($this->platformRole() !== null && ($this->isSuperAdmin() || app(PlatformSettings::class)->get('security.require_2fa', '1') !== '0'))
            || $this->ownedTenants()->exists()
            || $this->memberships()
                ->where('status', MembershipStatus::Active)
                ->whereHas('tenant', fn (Builder $tenant) => $tenant->where('require_staff_two_factor', true))
                ->exists();
    }

    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new PlatformVerifyEmail);
    }

    /** @param string $token */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new PlatformResetPassword($token));
    }
}
