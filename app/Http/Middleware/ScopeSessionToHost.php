<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ties a session to the place it began: the platform, or one restaurant. A session id carried to a
 * different place starts empty there, and the original session is left untouched.
 */
final class ScopeSessionToHost
{
    private const string KEY = '_context';

    public function handle(Request $request, Closure $next): Response
    {
        $session = $request->session();
        $context = tenant() === null ? 'platform' : 'tenant:'.tenant()->getTenantKey();

        if ($session->has(self::KEY) && $session->get(self::KEY) !== $context) {
            $session->flush();
            $session->migrate();
            $session->regenerateToken();
        }

        $session->put(self::KEY, $context);

        return $next($request);
    }
}
