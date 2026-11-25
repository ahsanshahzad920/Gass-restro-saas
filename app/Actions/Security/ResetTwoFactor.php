<?php

declare(strict_types=1);

namespace App\Actions\Security;

use App\Models\User;
use App\Notifications\TwoFactorWasReset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Removes someone's second factor, signs them out everywhere, and makes them enrol again.
 * Callers decide who may do this.
 */
final class ResetTwoFactor
{
    public function handle(User $user, string $reason, ?User $by = null, string $via = 'admin'): void
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw new InvalidArgumentException('A reason is required to reset two-factor authentication.');
        }

        DB::transaction(function () use ($user, $reason, $by, $via): void {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);

            $locked->forceFill([
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
                'must_enrol_two_factor' => true,
                'session_version' => $locked->session_version + 1,
                'remember_token' => Str::random(60),
            ])->save();
            $locked->tokens()->delete();

            $log = activity('security')->performedOn($locked)->event('two_factor.reset')
                ->withProperties(array_filter(['reason' => $reason, 'via' => $via, 'ip' => $via === 'admin' ? request()->ip() : null]));

            ($by === null ? $log->causedByAnonymous() : $log->causedBy($by))->log('Two-factor authentication reset');
        });

        DB::afterCommit(fn () => $user->notify(new TwoFactorWasReset(now()->toDayDateTimeString())));
    }
}
