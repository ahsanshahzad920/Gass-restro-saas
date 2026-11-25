<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Listeners\RecordPlatformLogin;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Ends the session of a platform user who was deactivated or signed out everywhere since it began. */
final class EnsureAccountIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return $next($request);
        }

        if (! $request->hasSession()) {
            abort_if($user->deactivated_at !== null, 401);

            return $next($request);
        }

        $message = match (true) {
            $user->deactivated_at !== null => __('This account has been deactivated.'),
            $request->session()->get(RecordPlatformLogin::SESSION_VERSION, $user->session_version) !== $user->session_version => __('You were signed out for security. Please sign in again.'),
            default => null,
        };

        if ($message === null) {
            return $next($request);
        }

        Auth::guard('web')->logoutCurrentDevice();
        $request->session()->invalidate();

        return redirect()->route('login')->withErrors(['email' => $message]);
    }
}
