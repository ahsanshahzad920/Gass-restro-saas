<?php

declare(strict_types=1);

namespace App\Actions\Staff;

use App\Enums\MembershipStatus;
use App\Models\Membership;
use App\Models\StaffInvitation;
use App\Models\User;
use App\Support\Branches\BranchAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AcceptInvitation
{
    public function handle(StaffInvitation $invitation, User $user): void
    {
        $tenant = $invitation->tenant;

        DB::transaction(fn () => $tenant->run(function () use ($invitation, $user): void {
            $locked = StaffInvitation::query()->lockForUpdate()->findOrFail($invitation->id);

            if (! $locked->isOpen() || $locked->email !== $user->email) {
                throw ValidationException::withMessages(['invitation' => __('This invitation is no longer valid.')]);
            }

            $membership = Membership::query()->firstWhere('user_id', $user->id) ?? new Membership;
            $membership->forceFill(['user_id' => $user->id, 'status' => MembershipStatus::Active])->save();
            $user->unsetRelation('roles')->syncRoles([$locked->role]);
            if ($locked->branch_ids !== null) {
                app(BranchAccess::class)->limit($membership, array_map(intval(...), $locked->branch_ids));
            }
            $locked->forceFill(['accepted_at' => now()])->save();

            activity('staff')->causedBy($user)->performedOn($membership)->event('staff.joined')->withProperties(['role' => $locked->role])->log('Staff member joined');
        }));

        $user->unsetRelation('roles');
    }
}
