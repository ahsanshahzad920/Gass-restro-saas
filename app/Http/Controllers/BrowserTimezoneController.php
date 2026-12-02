<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** First sign-in: take the timezone from the browser, once. Later changes happen in My account. */
final class BrowserTimezoneController
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        $tz = (string) $request->input('tz');
        if (! $user instanceof User || ! in_array($tz, timezone_identifiers_list(), true) || (bool) ($user->preferences['tz_set'] ?? false)) {
            return response()->json(['changed' => false]);
        }
        $changed = $user->timezone !== $tz;
        $user->forceFill(['timezone' => $tz, 'preferences' => ['tz_set' => true] + (array) $user->preferences])->save();

        return response()->json(['changed' => $changed]);
    }
}
