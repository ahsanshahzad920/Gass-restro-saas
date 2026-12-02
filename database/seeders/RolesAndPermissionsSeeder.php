<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\TenantPermission;
use App\Enums\TenantRole;
use App\Models\User;
use App\Support\Modules\ModulePermissions;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();

        foreach (TenantPermission::cases() as $permission) {
            Permission::query()->firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
        }

        // No team: these defaults are available to every restaurant.
        foreach (TenantRole::cases() as $role) {
            Role::query()
                ->firstOrCreate(['name' => $role->value, 'guard_name' => 'web', 'tenant_id' => null])
                ->syncPermissions(array_column($role->permissions(), 'value'));
        }

        app(ModulePermissions::class)->sync();

        // Pinned to the platform team, so it can never be assigned inside a restaurant.
        foreach (array_keys(User::PLATFORM_ROLES) as $platformRole) {
            Role::query()->firstOrCreate(['name' => $platformRole, 'guard_name' => 'web', 'tenant_id' => User::PLATFORM_TEAM]);
        }

        $registrar->forgetCachedPermissions();
    }
}
