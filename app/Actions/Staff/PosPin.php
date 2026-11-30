<?php

declare(strict_types=1);

namespace App\Actions\Staff;

use App\Models\Membership;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Quick user switching on the POS. A PIN never signs anyone in to the web.
 *
 * PINs are stored as a keyed hash so the database alone cannot reveal them,
 * and so a PIN can be checked for uniqueness inside one restaurant.
 */
final class PosPin
{
    public const int MAX_ATTEMPTS = 5;

    public const int LOCK_MINUTES = 5;

    public function set(Membership $membership, string $pin): void
    {
        if (preg_match('/^\d{4,6}$/', $pin) !== 1) {
            throw ValidationException::withMessages(['pin' => __('Use 4 to 6 digits.')]);
        }

        $hash = $this->hash($membership->tenant_id, $pin);

        if (Membership::query()->where('pos_pin', $hash)->whereKeyNot($membership->id)->exists()) {
            throw ValidationException::withMessages(['pin' => __('Someone else here already uses this PIN.')]);
        }

        $membership->forceFill(['pos_pin' => $hash, 'pos_pin_attempts' => 0, 'pos_pin_locked_until' => null])->save();
    }

    /** True when the PIN matches. Wrong tries count towards a short lock. */
    public function check(Membership $membership, string $pin): bool
    {
        return DB::transaction(function () use ($membership, $pin): bool {
            $locked = Membership::query()->lockForUpdate()->findOrFail($membership->id);

            if ($locked->pos_pin_locked_until?->isFuture() === true) {
                throw ValidationException::withMessages(['pin' => __('Too many wrong tries. Ask a manager to unlock, or wait a few minutes.')]);
            }

            if ($locked->pos_pin !== null && hash_equals($locked->pos_pin, $this->hash($locked->tenant_id, $pin))) {
                $locked->forceFill(['pos_pin_attempts' => 0, 'pos_pin_locked_until' => null])->save();

                return true;
            }

            $attempts = $locked->pos_pin_attempts + 1;
            $locked->forceFill($attempts >= self::MAX_ATTEMPTS
                ? ['pos_pin_attempts' => 0, 'pos_pin_locked_until' => now()->addMinutes(self::LOCK_MINUTES)]
                : ['pos_pin_attempts' => $attempts])->save();

            return false;
        });
    }

    /** An owner or manager lifts a lock at once. Every unlock is logged. */
    public function unlock(Membership $membership, User $by): void
    {
        if (! $by->can('staff.pin.unlock')) {
            throw new AuthorizationException;
        }

        Membership::query()->whereKey($membership->id)->update(['pos_pin_attempts' => 0, 'pos_pin_locked_until' => null]);
        $membership->refresh();

        activity('security')->causedBy($by)->performedOn($membership)->event('pos_pin.unlocked')
            ->withProperties(['user_id' => $membership->user_id])
            ->log('POS PIN unlocked');
    }

    private function hash(int $tenantId, string $pin): string
    {
        return hash_hmac('sha256', "pos-pin|{$tenantId}|{$pin}", (string) config('app.key'));
    }
}
