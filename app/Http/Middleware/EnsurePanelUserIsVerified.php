<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Tenancy\Impersonation;
use Closure;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** An admin may look at a restaurant whose owner has not confirmed their email yet. */
final class EnsurePanelUserIsVerified extends EnsureEmailIsVerified
{
    /**
     * @param  Request  $request
     * @param  string|null  $redirectToRoute
     */
    public function handle($request, Closure $next, $redirectToRoute = null): Response
    {
        return app(Impersonation::class)->active() ? $next($request) : parent::handle($request, $next, $redirectToRoute);
    }
}
