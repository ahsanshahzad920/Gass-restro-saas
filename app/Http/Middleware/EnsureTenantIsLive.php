<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Blocks every public, customer and API route of a restaurant that is not live. */
final class EnsureTenantIsLive
{
    public function handle(Request $request, Closure $next): Response
    {
        $tenant = tenant();

        if ($tenant->isLive()) {
            return $next($request);
        }

        $headers = ['Retry-After' => '3600', 'X-Robots-Tag' => 'noindex', 'Cache-Control' => 'no-store'];

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json(['message' => __('This restaurant is not available right now.')], 503, $headers);
        }

        return response()->view('tenant.unavailable', ['tenant' => $tenant], 503, $headers);
    }
}
