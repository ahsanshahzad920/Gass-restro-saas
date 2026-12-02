<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Impersonation\StartImpersonation;
use App\Actions\Impersonation\StopImpersonation;
use App\Actions\Tenants\ChangeTenantStatus;
use App\Enums\TenantStatus;
use App\Exceptions\Tenancy\InvalidTenantTransition;
use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\Tenant;
use App\Support\Settings\PlatformSettings;
use App\Support\Tenancy\Impersonation;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RestaurantController extends Controller
{
    public function index(Request $request, PlatformSettings $settings): View
    {
        $status = TenantStatus::tryFrom((string) $request->query('status'));

        return view('admin.restaurants', [
            'tenants' => Tenant::query()->with('owner')
                ->when($status, fn ($query) => $query->where('status', $status))
                ->latest('id')->paginate(25)->withQueryString(),
            'status' => $status,
            'inReview' => Tenant::query()->where('status', TenantStatus::PendingReview)->count(),
            'requiresApproval' => $settings->requiresRestaurantApproval(),
        ]);
    }

    public function show(Tenant $restaurant): View
    {
        return view('admin.restaurant', [
            'restaurant' => $restaurant->load('owner'),
            'activities' => Activity::query()->with('causer')->where('tenant_id', $restaurant->id)->latest('id')->limit(20)->get(),
        ]);
    }

    public function status(Request $request, Tenant $restaurant, ChangeTenantStatus $change): RedirectResponse
    {
        $needsReason = [TenantStatus::Rejected->value, TenantStatus::Suspended->value];
        $data = $request->validate([
            'status' => ['required', Rule::in([TenantStatus::Active->value, ...$needsReason])],
            'reason' => ['nullable', Rule::requiredIf(in_array($request->input('status'), $needsReason, true)), 'string', 'max:255'],
        ]);

        // Going live without a plan is the owner's path, so an admin cannot skip it here.
        abort_if($restaurant->status === TenantStatus::Pending, 422);

        try {
            $change->handle($restaurant, TenantStatus::from($data['status']), $request->user(), $data['reason'] ?? null);
        } catch (InvalidTenantTransition) {
            return back()->withErrors(['status' => __('The restaurant has changed since you opened this page. Please check it again.')]);
        }

        return back()->with('notice', __('Saved. The owner will get an email.'));
    }

    public function settings(Request $request, PlatformSettings $settings): RedirectResponse
    {
        $required = $request->boolean('require_approval');
        $settings->setRequiresRestaurantApproval($required);
        activity('settings')->event('settings.require_approval')->withProperties(['required' => $required])->log('Restaurant approval setting changed');

        return back()->with('notice', $required ? __('New restaurants now need approval.') : __('New restaurants now go live automatically.'));
    }

    public function impersonate(Request $request, Tenant $restaurant, StartImpersonation $start): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:255']]);
        $start->handle($request, $request->user(), $restaurant, $data['reason']);

        return redirect()->route('panel.home', $restaurant->slug);
    }

    public function stopImpersonating(Request $request, Impersonation $impersonation, StopImpersonation $stop): RedirectResponse
    {
        abort_unless($impersonation->active(), 404);

        $restaurant = Tenant::withTrashed()->find($impersonation->tenantId());
        $stop->handle($request);

        return $request->user() === null || $restaurant === null
            ? redirect()->route('login')
            : redirect()->to(url('admin/tenants/'.$restaurant->getRouteKey()))->with('notice', __('You are back in the admin panel.'));
    }
}
