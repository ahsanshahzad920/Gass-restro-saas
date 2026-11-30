<?php

declare(strict_types=1);

namespace App\Support\Modules;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Route;

/** The grouped sidebar for one area (hub, reports or settings), from the modules that are on. */
final readonly class ModuleNavigation
{
    public function __construct(private ModuleRegistry $registry, private TenantModules $modules) {}

    /** @return array<string, list<array{label: string, url: string, icon: string|null, active: bool}>> Group => items */
    public function for(string $area, Tenant $tenant, User $user): array
    {
        $groups = [];

        foreach ($this->registry->all() as $module) {
            if ($module->area !== $area || ! $this->modules->enabled($tenant, $module->key)) {
                continue;
            }

            foreach ($module->nav as $item) {
                if ((isset($item['permission']) && ! $user->can($item['permission'])) || ! Route::has($item['route'])) {
                    continue;
                }

                $groups[__($module->group)][] = [
                    'label' => __($item['label']),
                    'url' => route($item['route']),
                    'icon' => $item['icon'] ?? null,
                    'active' => request()->routeIs($item['route'].'*'),
                ];
            }
        }

        return $groups;
    }
}
