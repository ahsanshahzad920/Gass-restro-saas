<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class GuardTwoFactorDisable
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->requiresTwoFactor()) {
            return back()->withErrors(['two_factor' => __('Two-factor authentication is required for your role and cannot be turned off.')]);
        }

        return $next($request);
    }
}
