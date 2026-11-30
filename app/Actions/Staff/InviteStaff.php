<?php

declare(strict_types=1);

namespace App\Actions\Staff;

use App\Enums\MembershipStatus;
use App\Models\Membership;
use App\Models\StaffInvitation;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\StaffInvited;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

/** Needs the restaurant to be active. Inviting the same address again replaces the earlier link. */
final class InviteStaff
{
    /** @param list<int>|null $branchIds */
    public function handle(Tenant $tenant, User $inviter, string $email, string $role, ?array $branchIds = null): StaffInvitation
    {
        $email = Str::lower(trim($email));
        $this->assertMayGrant($inviter, $role);

        if (Membership::query()->where('status', MembershipStatus::Active)->whereHas('user', fn ($user) => $user->where('email', $email))->exists()) {
            throw ValidationException::withMessages(['email' => __('This person already works here.')]);
        }

        $token = Str::random(48);

        $invitation = DB::transaction(function () use ($inviter, $email, $role, $token, $branchIds): StaffInvitation {
            StaffInvitation::query()->where('email', $email)->whereNull('accepted_at')->whereNull('revoked_at')->update(['revoked_at' => now()]);

            $invitation = (new StaffInvitation)->forceFill([
                'invited_by_id' => $inviter->id,
                'email' => $email,
                'role' => $role,
                'branch_ids' => $branchIds,
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addDays((int) config('dinein.invitation_days')),
            ]);
            $invitation->save();

            activity('staff')->performedOn($invitation)->event('staff.invited')->withProperties(['email' => $email, 'role' => $role])->log('Staff member invited');

            return $invitation;
        });

        $url = URL::temporarySignedRoute('invitations.show', $invitation->expires_at, ['invitation' => $invitation->id, 'token' => $token]);

        Notification::route('mail', $email)->notify(new StaffInvited($tenant->name, $inviter->name, $role, $url));

        return $invitation;
    }

    /** Nobody can hand out a permission they do not have, and ownership is never invited. */
    public function assertMayGrant(User $inviter, string $roleName): void
    {
        $role = Role::findByName($roleName, 'web');
        $missing = $role->permissions->pluck('name')->reject(fn (string $permission): bool => $inviter->can($permission));

        if ($roleName === 'owner' || $roleName === User::SUPER_ADMIN || $missing->isNotEmpty()) {
            throw ValidationException::withMessages(['role' => __('You cannot give someone this role.')]);
        }
    }
}
