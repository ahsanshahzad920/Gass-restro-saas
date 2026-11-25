<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Ends the session of a platform user deactivated after signing in. */
final class EnsureAccountIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->deactivated_at !== null) {
            if ($request->hasSession()) {
                Auth::guard('web')->logoutCurrentDevice();
                $request->session()->invalidate();

                return redirect()->route('login')->withErrors(['email' => __('This account has been deactivated.')]);
            }

            abort(401);
        }

        return $next($request);
    }
}
