<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Actions\Impersonation\StopImpersonation;
use App\Models\Tenant;
use App\Support\Tenancy\Impersonation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Limits an impersonated session to one restaurant's back office, and ends it when it expires.
 * The Filament restaurant panel (filament.restaurant.*) and its Livewire requests are allowed; pages that belong to the
 * owner personally (profile, password, two-factor, platform pages) send the admin back to the Hub with a notice.
 */
final readonly class HandleImpersonation
{
    public function __construct(private Impersonation $impersonation, private StopImpersonation $stop) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->impersonation->active()) {
            return $next($request);
        }

        $admin = $this->impersonation->admin();

        if ($admin === null || ! $admin->canPlatform('tenants.impersonate') || $this->impersonation->expired() || $request->routeIs('logout')) {
            $tenant = Tenant::withTrashed()->find($this->impersonation->tenantId());
            $this->stop->handle($request);

            return $request->user() === null || $tenant === null
                ? redirect()->route('login')->with('notice', __('You are no longer viewing a restaurant.'))
                : redirect()->to(url('admin/tenants/'.$tenant->getRouteKey()))->with('notice', __('You are no longer viewing a restaurant.'));
        }

        if ($request->routeIs('panel.*', 'impersonation.stop', 'platform.impersonate.stop', 'filament.restaurant.*', 'livewire.*', 'filament.*')) {
            return $next($request);
        }

        abort_if($request->routeIs('styleguide', 'styleguide.*'), 404);
        // Owner-only pages: back to the back office with an explanation instead of an error page.
        $tenant = Tenant::query()->find($this->impersonation->tenantId());
        if ($request->isMethod('GET') && ! $request->expectsJson() && $tenant !== null) {
            return redirect()->to(url('manage/'.$tenant->slug.'/hub'))
                ->with('notice', __('That page belongs to the owner personally and is not available while viewing as them.'));
        }
        abort(403, __('This is only available to the owner.'));
    }
}
