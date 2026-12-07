<?php

declare(strict_types=1);

namespace App\Http\Controllers\Panel;

use App\Actions\Tenants\ChangeTenantStatus;
use App\Enums\MembershipStatus;
use App\Enums\TenantRole;
use App\Enums\TenantStatus;
use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Support\Modules\TenantModules;
use App\Support\Tenancy\TenantPlan;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    /** Restaurant switcher. One restaurant goes straight in. */
    public function index(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if ($user->platformRole() !== null) {
            return redirect()->route('filament.platform.pages.dashboard');
        }

        $tenants = Tenant::query()
            ->whereIn('id', $user->memberships()->where('status', MembershipStatus::Active)->pluck('tenant_id'))
            ->orderBy('name')
            ->get();

        return $tenants->count() === 1
            ? redirect()->route('panel.home', $tenants->sole()->getAttribute('slug'))
            : view('panel.restaurants', ['tenants' => $tenants]);
    }

    public function home(): View|RedirectResponse
    {
        $tenant = tenant();

        if ($tenant->status === TenantStatus::Suspended || $tenant->status === TenantStatus::Closed) {
            return view('panel.suspended');
        }

        // Any plan counts, including the fallback plan of a restaurant that never subscribed.
        $hasPlan = app(TenantPlan::class)->current($tenant) !== null;
        $ownerVerified = $tenant->owner->hasVerifiedEmail();

        // Nothing to sort out first: open the back office (its home is the Hub, or the first page the person may use).
        if ($tenant->status === TenantStatus::Active && $hasPlan && $ownerVerified) {
            // Kitchen staff land on the KDS and cashiers on the POS; everyone else on the back office home.
            $user = auth()->user();
            $pos = app(TenantModules::class)->enabled($tenant, 'pos');
            $page = match (true) {
                $pos && $user?->hasRole(TenantRole::Kitchen->value) === true && $user->can('kds.use') => '/kds',
                $pos && $user?->hasRole(TenantRole::Cashier->value) === true && $user->can('pos.use') => '/pos',
                default => '',
            };

            return redirect()->to(url('manage/'.$tenant->getAttribute('slug').$page));
        }

        return view('panel.home', ['hasPlan' => $hasPlan, 'ownerVerified' => $ownerVerified]);
    }

    public function resubmit(Request $request, ChangeTenantStatus $status): RedirectResponse
    {
        abort_unless(tenant()->owner_id === $request->user()->id && tenant()->status === TenantStatus::Rejected, 403);

        $status->handle(tenant(), TenantStatus::PendingReview, $request->user());

        return back()->with('notice', __('Sent for review.'));
    }
}
