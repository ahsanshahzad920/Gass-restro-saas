<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Models\User;
use App\Support\Tenancy\Impersonation;
use Illuminate\Auth\Events\Login;

final readonly class RecordPlatformLogin
{
    public function __construct(private Impersonation $impersonation) {}

    public function handle(Login $event): void
    {
        // An admin viewing a restaurant must not look like a login by its owner.
        if (! $event->user instanceof User || $this->impersonation->active()) {
            return;
        }

        $event->user->forceFill(['last_login_at' => now(), 'last_login_ip' => request()->ip()])->save();
    }
}
