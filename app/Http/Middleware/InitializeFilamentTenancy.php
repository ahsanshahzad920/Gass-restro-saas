<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Tenant;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Filament has already checked that the person may enter this restaurant (User::canAccessTenant).
 * This starts our own tenancy, so the fail-closed scope, permissions team and storage all follow it.
 * Persistent, so Livewire's shared update address runs it too.
 */
final class InitializeFilamentTenancy
{
    public function handle(Request $request, Closure $next): Response
    {
        $tenant = Filament::getTenant();

        abort_unless($tenant instanceof Tenant && $tenant->status->allowsDashboard(), 404);

        if (tenant()?->getTenantKey() !== $tenant->getTenantKey()) {
            tenancy()->initialize($tenant);
        }

        return $next($request);
    }

    public function terminate(): void
    {
        tenancy()->end();
    }
}
