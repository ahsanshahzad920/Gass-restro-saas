<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;

/** The signed-in person's display timezone (My account), falling back to the app timezone. Stored times stay UTC. */
final class UserTime
{
    public static function zone(): string
    {
        $user = auth()->user();
        $tz = $user instanceof User ? (string) $user->timezone : '';

        return in_array($tz, timezone_identifiers_list(), true) ? $tz : (string) config('app.timezone', 'UTC');
    }

    /** True until the person has a timezone of their own (set from the browser on first sign-in, or in My account). */
    public static function needsBrowserDefault(): bool
    {
        $user = auth()->user();

        return $user instanceof User && ! (bool) ($user->preferences['tz_set'] ?? false);
    }
}
