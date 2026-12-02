<?php

declare(strict_types=1);

namespace App\Support\Platform;

use App\Models\User;
use App\Notifications\PlatformAccountNotice;
use Illuminate\Support\Facades\Password;

/** "We created your restaurant": a set-password link (password broker token) in the owner_invite email. */
final class OwnerInvite
{
    public static function send(string $email, string $restaurant): void
    {
        $user = User::query()->where('email', $email)->first();
        if ($user === null) {
            return;
        }
        $token = Password::broker()->createToken($user);
        $user->notify(new PlatformAccountNotice('owner_invite', ['restaurant' => $restaurant, 'url' => route('password.reset', ['token' => $token, 'email' => $email])]));
    }
}
