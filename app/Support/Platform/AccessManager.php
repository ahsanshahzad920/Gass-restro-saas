<?php

declare(strict_types=1);

namespace App\Support\Platform;

use App\Models\PlatformPermissionOverride;
use App\Models\User;
use App\Notifications\PlatformAccountNotice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Every change to platform roles, role permissions, per-user overrides and platform accounts goes
 * through here, so the safety rules and the audit log cannot be skipped:
 *  - the last active Super admin cannot be removed, deactivated or demoted;
 *  - nobody removes their own Super admin role or deactivates themselves;
 *  - only Super admins grant the Super admin role or edit that role; its permissions are never edited.
 */
final readonly class AccessManager
{
    public function __construct(private PermissionRegistry $registry, private PlatformAccess $access) {}

    /** @return array{created: int, orphaned: int, restored: int} Creates new permissions, marks vanished ones orphaned (never deletes). */
    public function syncPermissions(): array
    {
        $wanted = array_map(PermissionRegistry::db(...), $this->registry->keys());
        $created = $restored = 0;
        foreach ($wanted as $name) {
            $p = Permission::query()->firstOrCreate(['name' => $name, 'guard_name' => 'web']);
            if ($p->wasRecentlyCreated) {
                $created++;
            } elseif ($p->getAttribute('orphaned_at') !== null) {
                $p->forceFill(['orphaned_at' => null])->save();
                $restored++;
            }
        }
        $orphaned = Permission::query()->where('name', 'like', PermissionRegistry::PREFIX.'%')->where('name', '!=', 'platform.admin')
            ->whereNotIn('name', $wanted)->whereNull('orphaned_at')->update(['orphaned_at' => now()]);

        $this->flush();

        return compact('created', 'orphaned', 'restored');
    }

    public function isSuperRole(Role $role): bool
    {
        return $role->name === User::SUPER_ADMIN && (int) $role->getAttribute('tenant_id') === User::PLATFORM_TEAM;
    }

    /**
     * @param  list<string>  $keys  Permission keys without the "platform." prefix.
     * @return array{added: list<string>, removed: list<string>}
     */
    public function syncRolePermissions(Role $role, array $keys, ?User $by): array
    {
        if ($this->isSuperRole($role)) {
            throw ValidationException::withMessages(['permissions' => __('The Super admin role always has every permission.')]);
        }
        $this->mustManageRoles($by);

        $before = $this->roleKeys($role);
        // An action without the right to see its list/record is useless: add what it implies.
        $keys = array_values(array_intersect($this->registry->withImplied(array_values(array_unique($keys))), $this->registry->keys()));
        $added = array_values(array_diff($keys, $before));
        $removed = array_values(array_diff($before, $keys));

        $role->syncPermissions(array_map(PermissionRegistry::db(...), $keys));
        foreach ($added as $k) {
            $this->log($by, $role, 'role.permission_enabled', "Enabled {$k} on role {$role->name}", ['permission' => $k, 'before' => false, 'after' => true]);
        }
        foreach ($removed as $k) {
            $this->log($by, $role, 'role.permission_disabled', "Disabled {$k} on role {$role->name}", ['permission' => $k, 'before' => true, 'after' => false]);
        }
        $this->flush();

        return compact('added', 'removed');
    }

    /** @return list<string> */
    public function roleKeys(Role $role): array
    {
        return $role->permissions()->where('name', 'like', PermissionRegistry::PREFIX.'%')->pluck('name')
            ->map(fn (string $n): string => substr($n, strlen(PermissionRegistry::PREFIX)))->values()->all();
    }

    /** @param list<string> $roleNames */
    public function setUserRoles(User $target, array $roleNames, ?User $by): void
    {
        $roleNames = array_values(array_unique($roleNames));
        $current = $this->access->roles($target);
        $byIsSuper = $by?->isSuperAdmin() ?? true;
        $hadSuper = in_array(User::SUPER_ADMIN, $current, true);
        $getsSuper = in_array(User::SUPER_ADMIN, $roleNames, true);

        if ($hadSuper !== $getsSuper && ! $byIsSuper) {
            throw ValidationException::withMessages(['roles' => __('Only a Super admin can grant or remove the Super admin role.')]);
        }
        if ($hadSuper && ! $getsSuper) {
            if ($by !== null && $by->is($target)) {
                throw ValidationException::withMessages(['roles' => __('You cannot remove your own Super admin role.')]);
            }
            $this->mustKeepOneSuperAdmin($target);
        }
        if ($current === $roleNames || (array_diff($current, $roleNames) === [] && array_diff($roleNames, $current) === [])) {
            return;
        }

        $this->asPlatformTeam(function () use ($target, $roleNames): void {
            $target->unsetRelation('roles')->syncRoles($roleNames);
        });

        $this->log($by, $target, 'user.roles_changed', 'Changed roles of '.$target->email, ['before' => $current, 'after' => $roleNames]);
        $this->access->forget($target);
        $target->notify(new PlatformAccountNotice('access_updated', ['roles' => implode(', ', $roleNames) ?: __('none')]));
    }

    /**
     * @param  array<string, array{effect: string, expires_at?: string|null, reason?: string|null}>  $overrides  key => override; keys missing = inherit.
     */
    public function setOverrides(User $target, array $overrides, ?User $by): void
    {
        $ids = Permission::query()->whereIn('name', array_map(PermissionRegistry::db(...), array_keys($overrides)))->pluck('id', 'name');
        $existing = PlatformPermissionOverride::query()->with('permission')->where('user_id', $target->id)->get()->keyBy(fn ($o) => substr((string) $o->permission?->name, strlen(PermissionRegistry::PREFIX)));
        $changed = false;

        foreach ($existing as $key => $row) {
            if (! isset($overrides[$key])) {
                $row->delete();
                $this->log($by, $target, 'user.override_removed', "Removed {$row->effect} {$key} for {$target->email}", ['permission' => $key, 'before' => $row->effect, 'after' => 'inherit']);
                $changed = true;
            }
        }
        foreach ($overrides as $key => $o) {
            $id = $ids[PermissionRegistry::db($key)] ?? null;
            if ($id === null || ! in_array($o['effect'], ['allow', 'deny'], true)) {
                continue;
            }
            $row = $existing[$key] ?? new PlatformPermissionOverride(['user_id' => $target->id, 'permission_id' => $id]);
            $expires = ($o['expires_at'] ?? null) ?: null;
            if ($row->exists && $row->effect === $o['effect'] && $row->expires_at?->toDateTimeString() === ($expires ? now()->parse($expires)->toDateTimeString() : null) && $row->reason === ($o['reason'] ?? null)) {
                continue;
            }
            $before = $row->exists ? $row->effect : 'inherit';
            $row->fill(['effect' => $o['effect'], 'expires_at' => $expires, 'reason' => $o['reason'] ?? null, 'set_by_id' => $by?->id])->save();
            $this->log($by, $target, 'user.override_set', ucfirst($o['effect'])." {$key} for {$target->email}".($expires ? " until {$expires}" : ''), ['permission' => $key, 'before' => $before, 'after' => $o['effect'], 'expires_at' => $expires]);
            $changed = true;
        }

        $this->access->forget($target);
        if ($changed) {
            $target->notify(new PlatformAccountNotice('access_updated', []));
        }
    }

    public function deactivate(User $target, ?User $by): void
    {
        if ($by !== null && $by->is($target)) {
            throw ValidationException::withMessages(['user' => __('You cannot deactivate yourself.')]);
        }
        if ($target->isSuperAdmin()) {
            $this->mustKeepOneSuperAdmin($target);
            if ($by !== null && ! $by->isSuperAdmin()) {
                throw ValidationException::withMessages(['user' => __('Only a Super admin can deactivate a Super admin.')]);
            }
        }

        $target->forceFill(['deactivated_at' => now()])->save();
        $this->killSessions($target);
        $this->log($by, $target, 'user.deactivated', 'Deactivated '.$target->email);
        $target->notify(new PlatformAccountNotice('deactivated', []));
    }

    public function reactivate(User $target, ?User $by): void
    {
        $target->forceFill(['deactivated_at' => null, 'locked_until' => null])->save();
        $this->log($by, $target, 'user.reactivated', 'Reactivated '.$target->email);
    }

    /** Removes every platform role and override and deactivates the account (the user row stays for the audit trail). */
    public function remove(User $target, ?User $by): void
    {
        if ($target->isSuperAdmin()) {
            $this->setUserRoles($target, [], $by); // runs the Super admin rules
        }
        $this->deactivate($target, $by);
        $this->asPlatformTeam(fn () => $target->unsetRelation('roles')->syncRoles([]));
        PlatformPermissionOverride::query()->where('user_id', $target->id)->delete();
        $target->forceFill(['invite_token' => null])->save();
        $this->log($by, $target, 'user.removed', 'Removed '.$target->email.' from the platform');
        $this->access->forget($target);
    }

    /** Ends every session of the person at once (AuthenticateSession compares session_version). */
    public function killSessions(User $target): void
    {
        $target->forceFill(['session_version' => $target->session_version + 1])->save();
        DB::table('sessions')->where('user_id', $target->id)->delete();
    }

    public function activeSuperAdmins(): int
    {
        return User::superAdmins()->count();
    }

    /** @param array<string, mixed> $properties */
    public function log(?User $by, mixed $subject, string $event, string $description, array $properties = []): void
    {
        activity('platform')->causedBy($by)->when($subject instanceof Model, fn ($a) => $a->performedOn($subject))
            ->event($event)->withProperties($properties)->log($description);
    }

    private function mustKeepOneSuperAdmin(User $target): void
    {
        if ($target->isSuperAdmin() && $target->deactivated_at === null && $this->activeSuperAdmins() <= 1) {
            throw ValidationException::withMessages(['roles' => __('This is the last active Super admin. Make someone else Super admin first.')]);
        }
    }

    private function mustManageRoles(?User $by): void
    {
        if ($by !== null && ! $by->can(PermissionRegistry::db('roles.manage'))) {
            throw ValidationException::withMessages(['permissions' => __('You do not have permission to change roles.')]);
        }
    }

    private function asPlatformTeam(callable $callback): void
    {
        $registrar = app(PermissionRegistrar::class);
        $team = $registrar->getPermissionsTeamId();
        try {
            $registrar->setPermissionsTeamId(User::PLATFORM_TEAM);
            $callback();
        } finally {
            $registrar->setPermissionsTeamId($team);
        }
    }

    private function flush(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->access->forget();
    }
}
