<?php

declare(strict_types=1);

namespace App\Support\Settings;

/** Applies Platform settings that change framework config: name, mail sender, CNAME target, reserved subdomains, Maps key. */
final class PlatformRuntime
{
    public static function apply(): void
    {
        rescue(function (): void {
            $s = app(PlatformSettings::class);
            $map = array_filter([
                'app.name' => $s->get('branding.name'),
                'mail.from.name' => $s->get('mail.from_name'),
                'mail.from.address' => $s->get('mail.from_address'),
                'dinein.dns.cname_target' => $s->get('domains.cname_target'),
                'services.google.maps_key' => $s->get('integrations.maps_key'),
            ], fn ($v) => $v !== null && $v !== '');
            config($map);

            $extra = array_values(array_filter(array_map(fn ($l) => strtolower(trim($l)), preg_split('/[\s,]+/', (string) $s->get('domains.reserved')) ?: [])));
            if ($extra !== []) {
                config(['dinein.reserved_subdomains' => array_values(array_unique([...(array) config('dinein.reserved_subdomains'), ...$extra]))]);
            }
        }, report: false);
    }
}
