<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Tenancy\Impersonation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class EnsureTwoFactorEnrolled
{
    public function __construct(private Impersonation $impersonation) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // While impersonating, the admin already passed their own two-factor check.
        if ($user instanceof User && ! $this->impersonation->active()
            && ! $user->hasEnabledTwoFactorAuthentication() && $user->requiresTwoFactor()) {
            // Short grace window (per session, from first encounter) so dev can keep working while
            // enrolling; 0 minutes (the default/production) enforces immediately on next sign-in.
            $graceMinutes = (int) config('dinein.two_factor_grace_minutes', 0);
            if ($graceMinutes > 0 && ! $request->routeIs('security')) {
                $since = (int) $request->session()->get('two_factor_grace_since', 0);
                if ($since === 0) {
                    $request->session()->put('two_factor_grace_since', $since = time());
                }
                if (time() < $since + $graceMinutes * 60) {
                    return $next($request); // still within grace
                }
            }

            abort_if($request->expectsJson(), 403, __('Set up two-factor authentication first.'));

            return redirect()->route('security')->with('notice', __('Your role needs two-factor authentication. Set it up to continue.'));
        }

        return $next($request);
    }
}
