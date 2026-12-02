<?php

declare(strict_types=1);

namespace App\Support;

use App\Support\Settings\PlatformSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/** Cloudflare Turnstile for the signup and contact forms. Without keys (Platform settings → Integrations) it is off. */
final class Turnstile
{
    public static function siteKey(): ?string
    {
        return app(PlatformSettings::class)->get('integrations.turnstile_site_key') ?: null;
    }

    public static function passes(Request $request, ?string $token = null): bool
    {
        $secret = app(PlatformSettings::class)->get('integrations.turnstile_secret');
        if (! $secret || self::siteKey() === null) {
            return true;
        }

        $response = rescue(fn () => Http::asForm()->timeout(8)->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
            'secret' => $secret, 'response' => $token ?? (string) $request->input('cf-turnstile-response'), 'remoteip' => $request->ip(),
        ]), null, false);

        return $response !== null && $response->json('success') === true;
    }
}
