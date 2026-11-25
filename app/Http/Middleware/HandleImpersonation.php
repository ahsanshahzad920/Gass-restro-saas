<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Actions\Impersonation\StopImpersonation;
use App\Support\Tenancy\Impersonation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Limits an impersonated session to one restaurant's dashboard, and ends it when it expires. */
final readonly class HandleImpersonation
{
    public function __construct(private Impersonation $impersonation, private StopImpersonation $stop) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->impersonation->active()) {
            return $next($request);
        }

        $admin = $this->impersonation->admin();

        if ($admin === null || ! $admin->isSuperAdmin() || $this->impersonation->expired() || $request->routeIs('logout')) {
            $this->stop->handle($request);

            return redirect()->route($request->user() === null ? 'login' : 'admin.restaurants')
                ->with('notice', __('You are no longer viewing a restaurant.'));
        }

        // Profile, password, two-factor and platform pages belong to the owner, not the admin.
        abort_unless($request->routeIs('panel.*', 'impersonation.stop'), $request->routeIs('styleguide', 'styleguide.*') ? 404 : 403, __('This page is not available while viewing as a restaurant.'));

        return $next($request);
    }
}
