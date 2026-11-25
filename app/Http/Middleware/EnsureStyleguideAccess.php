<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Tenancy\Impersonation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Open on a developer's machine. Elsewhere, super admins only, and nobody else learns it exists. */
final readonly class EnsureStyleguideAccess
{
    public function __construct(private Impersonation $impersonation) {}

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(app()->environment('local') || $this->isSignedInAdmin($request), 404);

        return $next($request);
    }

    private function isSignedInAdmin(Request $request): bool
    {
        $user = $request->user('web');

        return $user instanceof User
            && ! $this->impersonation->active()
            && $user->hasEnabledTwoFactorAuthentication()
            && $user->isSuperAdmin();
    }
}
