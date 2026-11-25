<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MembershipStatus;
use App\Models\Concerns\HasPublicUlid;
use App\Models\Scopes\TenantScope;
use App\Notifications\PlatformResetPassword;
use App\Notifications\PlatformVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Spatie\Permission\Traits\HasRoles;

/**
 * Platform login: super admins, restaurant owners and staff. People ordering food are Customers.
 */
class User extends Authenticatable implements MustVerifyEmail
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
        $registrar = app(PermissionRegistrar::class);
        $team = $registrar->getPermissionsTeamId();

        try {
            $registrar->setPermissionsTeamId(self::PLATFORM_TEAM);
            $this->unsetRelation('roles')->assignRole(self::SUPER_ADMIN);
        } finally {
            $registrar->setPermissionsTeamId($team);
            $this->unsetRelation('roles');
        }
    }

    /** Mandatory for super admins, owners and after a reset. Staff follow the setting of their restaurants. */
    public function requiresTwoFactor(): bool
    {
        return $this->must_enrol_two_factor
            || $this->isSuperAdmin()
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
