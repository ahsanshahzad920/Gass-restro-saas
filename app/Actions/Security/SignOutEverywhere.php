<?php

declare(strict_types=1);

namespace App\Actions\Security;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Ends every session, remembered login and API token of a person. They can sign in again.
 * A person has one account for every restaurant, so this signs them out everywhere.
 */
final class SignOutEverywhere
{
    public function handle(User $user, User $by): void
    {
        DB::transaction(function () use ($user, $by): void {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);
            $locked->forceFill(['session_version' => $locked->session_version + 1, 'remember_token' => Str::random(60)])->save();
            $locked->tokens()->delete();

            activity('security')->causedBy($by)->performedOn($locked)->event('sessions.revoked')->log('Signed out everywhere');
        });
    }
}
