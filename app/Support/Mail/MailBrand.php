<?php

declare(strict_types=1);

namespace App\Support\Mail;

use App\Support\Design\DesignTokens;
use App\Support\Settings\PlatformSettings;
use Illuminate\Support\Facades\Storage;

/** Platform branding for emails (Settings › Branding): header logo, name and the button colour. */
final class MailBrand
{
    /** Absolute URL of the uploaded email header logo, or null when none is set. */
    public static function logo(): ?string
    {
        $path = app(PlatformSettings::class)->get('branding.email_logo');
        if ($path === null || $path === '') {
            return null;
        }

        return str_starts_with($path, 'http') ? $path : url(Storage::disk('public')->url($path));
    }

    public static function name(): string
    {
        return (string) (app(PlatformSettings::class)->get('branding.name') ?: config('app.name'));
    }

    /** Brand primary colour (Settings › Branding), else the design system's primary. */
    public static function color(): string
    {
        $c = (string) app(PlatformSettings::class)->get('branding.primary_color');

        return preg_match('/^#[0-9a-f]{6}$/i', $c) === 1 ? $c : (DesignTokens::load()->light['primary'] ?? '#1a5a3e');
    }

    /**
     * Takes the main call-to-action out of a template body: the last line that is only a Markdown link.
     *
     * @return array{body: string, label: ?string, url: ?string}
     */
    public static function action(string $body): array
    {
        if (preg_match_all('/^[ \t]*\[([^\]\n]+)\]\((\S+?)\)[ \t]*$/m', $body, $m, PREG_OFFSET_CAPTURE) === 0) {
            return ['body' => $body, 'label' => null, 'url' => null];
        }
        $i = count($m[0]) - 1;
        [$line, $at] = $m[0][$i];

        return ['body' => rtrim(substr($body, 0, $at).substr($body, $at + strlen($line))), 'label' => $m[1][$i][0], 'url' => $m[2][$i][0]];
    }
}
