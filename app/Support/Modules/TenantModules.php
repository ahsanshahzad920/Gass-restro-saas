<?php

declare(strict_types=1);

namespace App\Support\Modules;

use App\Models\Tenant;
use App\Models\TenantModule;
use App\Support\Tenancy\TenantPlan;

/**
 * What is switched on for one restaurant: core modules, plus modules the plan includes,
 * the owner has not switched off, and whose dependencies are on.
 *
 * Switching off only hides a module. Its data stays and returns when it is switched on again.
 */
final class TenantModules
{
    /** @var array<int, array<string, bool>> */
    private array $resolved = [];

    public function __construct(private readonly ModuleRegistry $registry, private readonly TenantPlan $plan) {}

    public function enabled(Tenant $tenant, string $key): bool
    {
        return $this->map($tenant)[$key] ?? false;
    }

    /** @return list<string> */
    public function enabledKeys(Tenant $tenant): array
    {
        return array_keys(array_filter($this->map($tenant)));
    }

    public function entitled(Tenant $tenant, string $key): bool
    {
        $module = $this->registry->get($key);

        if ($module->core) {
            return true;
        }

        $features = $this->plan->current($tenant)->features ?? [];

        return ($features[$module->feature] ?? false) === true;
    }

    /** Record the owner's choice. Core modules cannot be switched off. */
    public function toggle(Tenant $tenant, string $key, bool $on): void
    {
        if ($this->registry->get($key)->core && ! $on) {
            throw new ModuleException("The core module {$key} cannot be switched off.");
        }

        $tenant->run(fn () => TenantModule::query()->updateOrCreate(['module' => $key], ['is_enabled' => $on]));

        $this->forget($tenant);
    }

    public function forget(?Tenant $tenant = null): void
    {
        if ($tenant === null) {
            $this->resolved = [];
        } else {
            unset($this->resolved[$tenant->id]);
        }
    }

    /** @return array<string, bool> */
    private function map(Tenant $tenant): array
    {
        if (isset($this->resolved[$tenant->id])) {
            return $this->resolved[$tenant->id];
        }

        $features = $this->plan->current($tenant)->features ?? [];
        $choices = TenantModule::withoutTenancy()->where('tenant_id', $tenant->id)->pluck('is_enabled', 'module')->all();
        $map = [];

        foreach ($this->registry->all() as $key => $module) {
            $on = $module->core
                || (($features[$module->feature] ?? false) === true && ($choices[$key] ?? true) === true);

            foreach ($module->requires as $required) {
                $on = $on && ($map[$required] ?? false);
            }

            $map[$key] = $on;
        }

        return $this->resolved[$tenant->id] = $map;
    }
}
