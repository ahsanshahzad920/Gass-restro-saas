<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Support\Modules\TenantModules;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Answers 404 for a module the current restaurant does not have. Fails closed without a restaurant. */
final readonly class EnsureModuleEnabled
{
    public function __construct(private TenantModules $modules) {}

    public function handle(Request $request, Closure $next, string $module): Response
    {
        $tenant = tenant();

        abort_unless($tenant instanceof Tenant && $this->modules->enabled($tenant, $module), 404);

        return $next($request);
    }
}
