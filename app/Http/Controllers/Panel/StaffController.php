<?php

declare(strict_types=1);

namespace App\Http\Controllers\Panel;

use App\Actions\Staff\InviteStaff;
use App\Enums\MembershipStatus;
use App\Enums\TenantRole;
use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Models\StaffInvitation;
use App\Models\Tenant;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class StaffController extends Controller
{
    public function index(Request $request): View
    {
        return view('panel.staff', [
            'memberships' => Membership::query()->with('user.roles')->orderBy('id')->get(),
            'invitations' => StaffInvitation::query()->open()->latest('id')->get(),
            'roles' => TenantRole::invitable(),
            'isOwner' => tenant()->owner_id === $request->user()->id,
        ]);
    }

    public function invite(Request $request, InviteStaff $invite): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email:rfc', 'max:255'],
            'role' => ['required', Rule::in(array_column(TenantRole::invitable(), 'value'))],
        ]);

        $invite->handle(tenant(), $request->user(), $data['email'], $data['role']);

        return back()->with('notice', __('Invitation sent to :email.', ['email' => $data['email']]));
    }

    public function revoke(StaffInvitation $invitation): RedirectResponse
    {
        $invitation->forceFill(['revoked_at' => now()])->save();
        activity('staff')->performedOn($invitation)->event('staff.invitation_revoked')->log('Invitation revoked');

        return back()->with('notice', __('Invitation cancelled.'));
    }

    public function toggle(Request $request, Membership $membership): RedirectResponse
    {
        // Nobody can lock out the owner or themselves.
        abort_if($membership->user_id === tenant()->owner_id || $membership->user_id === $request->user()->id, 403);
        abort_unless($this->outranks($request, $membership), 403);

        $status = $membership->status === MembershipStatus::Active ? MembershipStatus::Disabled : MembershipStatus::Active;
        $membership->forceFill(['status' => $status])->save();
        activity('staff')->performedOn($membership)->event("staff.{$status->value}")->log('Staff access changed');

        return back()->with('notice', $status === MembershipStatus::Active ? __('Access restored.') : __('Access removed.'));
    }

    public function security(Request $request): RedirectResponse
    {
        abort_unless(tenant()->owner_id === $request->user()->id, 403);

        $required = $request->boolean('require_staff_two_factor');
        $tenant = Tenant::query()->findOrFail(tenant()->id);
        $tenant->forceFill(['require_staff_two_factor' => $required])->save();
        activity('staff')->performedOn($tenant)->event('staff.two_factor_policy')->withProperties(['required' => $required])->log('Staff two-factor policy changed');

        return back()->with('notice', $required ? __('Staff must now use two-factor authentication.') : __('Two-factor authentication is optional for staff.'));
    }

    /** A manager cannot disable someone who holds permissions they do not have. */
    private function outranks(Request $request, Membership $membership): bool
    {
        return $membership->user->getAllPermissions()->pluck('name')
            ->every(fn (string $permission): bool => $request->user()->can($permission));
    }
}
