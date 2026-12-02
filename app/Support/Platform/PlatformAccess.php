<?php

declare(strict_types=1);

namespace App\Support\Platform;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Decides every "platform.*" ability (registered as a Gate::before in AppServiceProvider):
 *   1. Super admin → yes.
 *   2. An active Deny override on the person → no.
 *   3. An active Allow override → yes.
 *   4. A permission of any of the person's platform roles (spatie roles on team 0) → yes.
 * Resolved fresh for each request (scoped binding), so changes apply on the next request.
 */
final class PlatformAccess
{
    /** @var array<int, array{super: bool, roles: list<string>, granted: array<string, list<string>>, overrides: array<string, array{effect: string, expires_at: string|null, reason: string|null}>}> */
    private array $cache = [];

    public function allows(User $user, string $key): bool
    {
        return $this->explain($user, $key)['allowed'];
    }

    /** @return array{allowed: bool, reason: string} */
    public function explain(User $user, string $key): array
    {
        $key = str_starts_with($key, PermissionRegistry::PREFIX) ? substr($key, strlen(PermissionRegistry::PREFIX)) : $key;
        $s = $this->state($user);

        if ($user->deactivated_at !== null) {
            return ['allowed' => false, 'reason' => __('Account is deactivated')];
        }
        if ($s['super']) {
            return ['allowed' => true, 'reason' => __('Super admin: every permission')];
        }
        $override = $s['overrides'][$key] ?? null;
        if ($override !== null && $override['effect'] === 'deny') {
            return ['allowed' => false, 'reason' => __('Denied for this user').($override['reason'] ? ' ('.$override['reason'].')' : '')];
        }
        if ($override !== null && $override['effect'] === 'allow') {
            return ['allowed' => true, 'reason' => __('Granted to this user').($override['expires_at'] ? ' '.__('until :date', ['date' => $override['expires_at']]) : '')];
        }
        if (isset($s['granted'][$key])) {
            return ['allowed' => true, 'reason' => __('From role :roles', ['roles' => implode(', ', $s['granted'][$key])])];
        }

        return ['allowed' => false, 'reason' => $s['roles'] === [] ? __('No platform role') : __('None of the roles :roles has it', ['roles' => implode(', ', $s['roles'])])];
    }

    /** @return list<string> Platform role names of the person. */
    public function roles(User $user): array
    {
        return $this->state($user)['roles'];
    }

    /** @return array<string, list<string>> Permission key => roles that give it. */
    public function fromRoles(User $user): array
    {
        return $this->state($user)['granted'];
    }

    /** @return array<string, array{effect: string, expires_at: string|null, reason: string|null}> */
    public function overrides(User $user): array
    {
        return $this->state($user)['overrides'];
    }

    public function forget(?User $user = null): void
    {
        if ($user === null) {
            $this->cache = [];
        } else {
            unset($this->cache[$user->id]);
        }
    }

    /** @return array{super: bool, roles: list<string>, granted: array<string, list<string>>, overrides: array<string, array{effect: string, expires_at: string|null, reason: string|null}>} */
    private function state(User $user): array
    {
        if (isset($this->cache[$user->id])) {
            return $this->cache[$user->id];
        }

        $roles = DB::table('model_has_roles')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.model_type', $user->getMorphClass())->where('model_has_roles.model_id', $user->id)
            ->where('model_has_roles.tenant_id', User::PLATFORM_TEAM)->where('roles.tenant_id', User::PLATFORM_TEAM)
            ->pluck('roles.name', 'roles.id')->all();

        $granted = [];
        if ($roles !== []) {
            $rows = DB::table('role_has_permissions')->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
                ->join('roles', 'roles.id', '=', 'role_has_permissions.role_id')
                ->whereIn('role_has_permissions.role_id', array_keys($roles))->where('permissions.name', 'like', PermissionRegistry::PREFIX.'%')
                ->whereNull('permissions.orphaned_at')
                ->get(['permissions.name', 'roles.name as role']);
            foreach ($rows as $row) {
                $granted[substr((string) $row->name, strlen(PermissionRegistry::PREFIX))][] = (string) $row->role;
            }
        }

        $overrides = [];
        $rows = DB::table('platform_user_permission_overrides')->join('permissions', 'permissions.id', '=', 'platform_user_permission_overrides.permission_id')
            ->where('user_id', $user->id)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->get(['permissions.name', 'effect', 'expires_at', 'reason']);
        foreach ($rows as $row) {
            $overrides[substr((string) $row->name, strlen(PermissionRegistry::PREFIX))] = ['effect' => (string) $row->effect, 'expires_at' => $row->expires_at, 'reason' => $row->reason];
        }

        return $this->cache[$user->id] = [
            'super' => in_array(User::SUPER_ADMIN, $roles, true),
            'roles' => array_values($roles),
            'granted' => $granted,
            'overrides' => $overrides,
        ];
    }
}
