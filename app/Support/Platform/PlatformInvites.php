<?php

declare(strict_types=1);

namespace App\Support\Platform;

use App\Models\User;
use App\Notifications\PlatformAccountNotice;
use App\Support\Settings\PlatformSettings;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/** Platform invites: a signed link with a one-time token (revocable), valid for security.invite_hours. */
final readonly class PlatformInvites
{
    public function __construct(private PlatformAccess $access) {}

    public function send(User $user, ?User $by): void
    {
        $hours = (int) app(PlatformSettings::class)->get('security.invite_hours', '72');
        $token = Str::random(48);
        $user->forceFill(['invite_token' => hash('sha256', $token), 'invited_at' => now(), 'invite_accepted_at' => null])->save();

        $url = URL::temporarySignedRoute('platform.invite', now()->addHours($hours), ['user' => $user->ulid, 'token' => $token]);
        $user->notify(new PlatformAccountNotice('invite', [
            'url' => $url, 'hours' => (string) $hours, 'by' => $by?->name,
            'roles' => implode(', ', array_map(fn (string $r): string => __(User::PLATFORM_ROLES[$r] ?? $r), $this->access->roles($user))),
        ]));
    }

    public function revoke(User $user): void
    {
        $user->forceFill(['invite_token' => null])->save();
    }
}
