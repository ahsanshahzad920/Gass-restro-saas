<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Models\User;
use App\Support\Tenancy\Impersonation;
use Illuminate\Auth\Events\Login;

final readonly class RecordPlatformLogin
{
    public const string SESSION_VERSION = 'session_version';

    public function __construct(private Impersonation $impersonation) {}

    public function handle(Login $event): void
    {
        if (! $event->user instanceof User) {
            return;
        }

        if (request()->hasSession()) {
            request()->session()->put(self::SESSION_VERSION, $event->user->session_version);
        }

        // An admin viewing a restaurant must not look like a login by its owner.
        if (! $this->impersonation->active() && ($event->user->hasEnabledTwoFactorAuthentication() || ! $event->user->requiresTwoFactor())) {
            $event->user->forceFill(['last_login_at' => now(), 'last_login_ip' => request()->ip()])->save();
        }
    }
}
