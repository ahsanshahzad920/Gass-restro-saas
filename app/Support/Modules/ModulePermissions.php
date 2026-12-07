<?php

declare(strict_types=1);

namespace App\Support\Modules;

use App\Enums\TenantRole;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Creates every module permission and gives the default roles what their manifests grant.
 * The Owner always has everything. Run by the roles seeder and by `modules:sync`.
 */
final readonly class ModulePermissions
{
    public function __construct(private ModuleRegistry $registry) {}

    /** @return array<string, list<string>> Role => module permissions. */
    public function grants(): array
    {
        $grants = [];

        foreach (TenantRole::cases() as $role) {
            $grants[$role->value] = [];
        }

        foreach ($this->registry->all() as $module) {
            $names = $module->permissionNames();
            $grants[TenantRole::Owner->value] = [...$grants[TenantRole::Owner->value], ...$names];

            foreach ($module->grants as $role => $granted) {
                if (! isset($grants[$role])) {
                    throw new ModuleException("Module {$module->key} grants to an unknown role {$role}.");
                }

                $granted = $granted === '*' ? $names : (array) $granted;
                $unknown = array_diff($granted, $names);

                if ($unknown !== []) {
                    throw new ModuleException("Module {$module->key} grants permissions it does not define: ".implode(', ', $unknown).'.');
                }

                $grants[$role] = [...$grants[$role], ...$granted];
            }
        }

        return array_map(fn (array $names): array => array_values(array_unique($names)), $grants);
    }

    /**
     * Safe after every migrate: creates only the module permissions that do not exist yet and gives each
     * new one to the roles that get it by default. Existing role edits are never touched or revoked.
     *
     * @return list<string> the permissions created
     */
    public function addMissing(): array
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();

        $existing = Permission::query()->where('guard_name', 'web')->pluck('name')->all();
        $created = [];
        foreach ($this->registry->all() as $module) {
            foreach (array_diff($module->permissionNames(), $existing) as $name) {
                Permission::query()->create(['name' => $name, 'guard_name' => 'web']);
                $created[] = $name;
            }
        }

        if ($created !== []) {
            foreach ($this->grants() as $role => $names) {
                $new = array_values(array_intersect($names, $created));
                if ($new !== []) {
                    Role::query()->firstOrCreate(['name' => $role, 'guard_name' => 'web', 'tenant_id' => null])->givePermissionTo($new);
                }
            }
            $registrar->forgetCachedPermissions();
        }

        return $created;
    }

    public function sync(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();

        foreach ($this->registry->all() as $module) {
            foreach ($module->permissionNames() as $name) {
                Permission::query()->firstOrCreate(['name' => $name, 'guard_name' => 'web']);
            }
        }

        foreach ($this->grants() as $role => $names) {
            $base = array_column(TenantRole::from($role)->permissions(), 'value');

            Role::query()
                ->firstOrCreate(['name' => $role, 'guard_name' => 'web', 'tenant_id' => null])
                ->syncPermissions([...$base, ...$names]);
        }

        $registrar->forgetCachedPermissions();
    }
}
