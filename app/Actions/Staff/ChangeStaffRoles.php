<?php

declare(strict_types=1);

namespace App\Actions\Staff;

use App\Enums\MembershipStatus;
use App\Enums\TenantRole;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Changes someone's roles or access in the current restaurant.
 * A restaurant always keeps at least one active Owner, and nobody can remove their own Owner rights.
 */
final class ChangeStaffRoles
{
    /** @param list<string> $roles */
    public function roles(Membership $membership, array $roles, User $by): void
    {
        DB::transaction(function () use ($membership, $roles, $by): void {
            $user = User::query()->findOrFail($membership->user_id);
            $losesOwner = $user->hasRole(TenantRole::Owner->value) && ! in_array(TenantRole::Owner->value, $roles, true);

            if ($losesOwner) {
                $this->guardOwnerLoss($membership, $by);
            }

            $before = $user->getRoleNames()->all();
            $user->syncRoles($roles);
            $user->unsetRelation('roles');

            activity('staff')->causedBy($by)->performedOn($membership)->event('staff.roles')
                ->withProperties(['old' => ['roles' => $before], 'attributes' => ['roles' => $roles]])
                ->log('Roles changed');
        });
    }

    public function status(Membership $membership, MembershipStatus $status, User $by): void
    {
        DB::transaction(function () use ($membership, $status, $by): void {
            $user = User::query()->findOrFail($membership->user_id);

            if ($status !== MembershipStatus::Active) {
                if ($membership->user_id === $by->id) {
                    throw ValidationException::withMessages(['status' => __('You cannot suspend yourself.')]);
                }

                if ($user->hasRole(TenantRole::Owner->value)) {
                    $this->guardOwnerLoss($membership, $by);
                }
            }

            $membership->forceFill(['status' => $status])->save();
            activity('staff')->causedBy($by)->performedOn($membership)->event("staff.{$status->value}")->log('Staff access changed');
        });
    }

    private function guardOwnerLoss(Membership $membership, User $by): void
    {
        if ($membership->user_id === $by->id) {
            throw ValidationException::withMessages(['roles' => __('You cannot remove your own Owner rights. Ask another Owner.')]);
        }

        if ($membership->user_id === tenant()?->owner_id) {
            throw ValidationException::withMessages(['roles' => __('The account owner keeps Owner rights. Transfer ownership first.')]);
        }

        $others = Membership::query()
            ->lockForUpdate()
            ->where('status', MembershipStatus::Active)
            ->whereKeyNot($membership->id)
            ->pluck('user_id');

        $remaining = User::query()->whereKey($others)->role(TenantRole::Owner->value)->count();

        if ($remaining === 0) {
            throw ValidationException::withMessages(['roles' => __('A restaurant needs at least one active Owner.')]);
        }
    }
}
