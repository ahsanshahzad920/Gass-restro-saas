<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** /admin for someone signed in without a platform role: explain and offer the platform sign-in instead of a bare 403. */
final class RedirectNonPlatformUsers
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->platformRole() === null) {
            return redirect()->route('platform.login')->with('notice', __('Please sign in with a platform account.'));
        }

        return $next($request);
    }
}
