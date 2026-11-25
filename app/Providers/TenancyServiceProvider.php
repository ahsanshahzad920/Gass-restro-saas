<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\User;
use App\Support\Tenancy\Impersonation;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Spatie\Permission\PermissionRegistrar;
use Stancl\Tenancy\Events\TenancyEnded;
use Stancl\Tenancy\Events\TenancyInitialized;
use Stancl\Tenancy\Listeners\BootstrapTenancy;
use Stancl\Tenancy\Listeners\RevertToCentralContext;

class TenancyServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->useTeam(User::PLATFORM_TEAM);

        $this->shareWithDashboard();

        Event::listen(TenancyInitialized::class, BootstrapTenancy::class);
        Event::listen(TenancyEnded::class, RevertToCentralContext::class);

        // Roles are per restaurant, so they follow the active tenant.
        Event::listen(TenancyInitialized::class, fn (TenancyInitialized $event) => $this->useTeam((int) $event->tenancy->tenant?->getTenantKey()));
        Event::listen(TenancyEnded::class, fn () => $this->useTeam(User::PLATFORM_TEAM));
    }

    /** Evaluated on render. Shared view data would survive into the next request under Octane. */
    private function shareWithDashboard(): void
    {
        View::composer(['panel.*', 'components.layouts.panel', 'components.layouts.app'], function ($view): void {
            if (tenant() !== null) {
                $view->with('tenant', tenant())->with('impersonating', $this->app->make(Impersonation::class)->active());
            }
        });
    }

    private function useTeam(int $team): void
    {
        $this->app->make(PermissionRegistrar::class)->setPermissionsTeamId($team);

        // Drop roles loaded for the previous team. hasUser() never triggers a session lookup.
        if ($this->app->resolved('auth') && Auth::guard('web')->hasUser()) {
            Auth::guard('web')->user()?->unsetRelation('roles')->unsetRelation('permissions');
        }
    }
}
