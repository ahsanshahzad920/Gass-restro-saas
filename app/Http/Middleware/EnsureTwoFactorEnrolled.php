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
            abort_if($request->expectsJson(), 403, __('Set up two-factor authentication first.'));

            return redirect()->route('security')->with('notice', __('Your role needs two-factor authentication. Set it up to continue.'));
        }

        return $next($request);
    }
}
