<?php

declare(strict_types=1);

namespace App\Support\Modules;

use App\Models\Tenant;

/**
 * Base for module listeners. The event is ignored while the module is off for the restaurant.
 * Queued listeners also get the job middleware, so a module switched off after queueing is respected.
 */
abstract class ModuleListener implements ModuleAware
{
    final public function handle(object $event): void
    {
        $tenant = tenant();

        if ($tenant instanceof Tenant && app(TenantModules::class)->enabled($tenant, $this->module())) {
            $this->react($event);
        }
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [new SkipWhenModuleDisabled($this->module())];
    }

    abstract protected function react(object $event): void;
}
