<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\MembershipStatus;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\Impersonation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Activates the restaurant in the dashboard URL, if this person may work there. */
final readonly class InitializePanelTenancy
{
    public function __construct(private Impersonation $impersonation) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $tenant = Tenant::query()->where('slug', $request->route('restaurant'))->first();

        // 404 rather than 403: the dashboard never confirms that another restaurant exists.
        abort_unless($tenant !== null && $user instanceof User && $this->mayEnter($user, $tenant), 404);

        tenancy()->initialize($tenant);
        $request->route()->forgetParameter('restaurant');

        if (! $tenant->status->allowsDashboard() && ! $request->routeIs('panel.home')) {
            abort_unless($request->isMethod('GET'), 403);

            return redirect()->route('panel.home', $tenant->slug);
        }

        return $next($request);
    }

    public function terminate(): void
    {
        tenancy()->end();
    }

    private function mayEnter(User $user, Tenant $tenant): bool
    {
        if ($this->impersonation->active() && $this->impersonation->tenantId() !== $tenant->id) {
            return false;
        }

        return $user->memberships()
            ->where('tenant_id', $tenant->id)
            ->where('status', MembershipStatus::Active)
            ->exists();
    }
}
