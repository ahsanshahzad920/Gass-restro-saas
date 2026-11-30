<?php

declare(strict_types=1);

namespace App\Support\Staff;

use App\Enums\TenantRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Spatie\Permission\Models\Role;

/**
 * Roles that exist in the current restaurant: the shared defaults plus its own copies.
 * Nobody can hand out a role with permissions they do not have, and only an Owner can make an Owner.
 */
final class AssignableRoles
{
    /** @return Collection<int, Role> */
    public function all(): Collection
    {
        return Role::query()
            ->with('permissions')
            ->where(fn ($query) => $query->whereNull('tenant_id')->orWhere('tenant_id', tenant()?->getTenantKey()))
            ->where('name', '!=', User::SUPER_ADMIN)
            ->orderByRaw('tenant_id is null desc')
            ->orderBy('name')
            ->get();
    }

    /** @return array<string, string> name => label */
    public function options(User $by): array
    {
        return $this->all()
            ->filter(fn (Role $role): bool => $this->mayGrant($by, $role))
            ->mapWithKeys(fn (Role $role): array => [$role->name => TenantRole::tryFrom($role->name)?->label() ?? $role->name])
            ->all();
    }

    public function mayGrant(User $by, Role $role): bool
    {
        if ($role->name === TenantRole::Owner->value) {
            return $by->hasRole(TenantRole::Owner->value);
        }

        return $role->permissions->every(fn ($permission): bool => $by->can($permission->name));
    }

    public function find(string $name): ?Role
    {
        return $this->all()->firstWhere('name', $name);
    }
}
