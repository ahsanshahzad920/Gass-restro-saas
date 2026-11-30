<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Modules\ModulePermissions;
use App\Support\Modules\ModuleRegistry;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('modules:sync')]
#[Description('Check every module manifest and create its permissions and default role grants')]
final class SyncModules extends Command
{
    public function handle(ModuleRegistry $registry, ModulePermissions $permissions): int
    {
        $permissions->sync();

        $this->table(['Module', 'Core', 'Needs', 'Permissions'], array_map(fn ($module): array => [
            $module->key,
            $module->core ? 'yes' : '',
            implode(', ', $module->requires),
            count($module->permissionNames()),
        ], array_values($registry->all())));

        return self::SUCCESS;
    }
}
