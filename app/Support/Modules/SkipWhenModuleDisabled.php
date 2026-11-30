<?php

declare(strict_types=1);

namespace App\Support\Modules;

use App\Models\Tenant;
use Closure;

/**
 * Job middleware. A queued job for a module that has been switched off is dropped, not retried.
 * Without a restaurant in context it is dropped too, so it fails closed.
 */
final readonly class SkipWhenModuleDisabled
{
    public function __construct(private string $module) {}

    public function handle(object $job, Closure $next): mixed
    {
        $tenant = tenant();

        if ($tenant instanceof Tenant && app(TenantModules::class)->enabled($tenant, $this->module)) {
            return $next($job);
        }

        return null;
    }
}
