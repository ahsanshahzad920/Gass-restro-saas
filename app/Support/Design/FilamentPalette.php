<?php

declare(strict_types=1);

namespace App\Support\Design;

/** Filament's colour scales, built from our tokens rather than from its own defaults. */
final class FilamentPalette
{
    /** @return array<string, array<int, string>> */
    public static function from(DesignTokens $tokens): array
    {
        $l = $tokens->light;
        $d = $tokens->dark;

        return [
            // Filament takes page, card, border and text colours in both themes from this one scale.
            'gray' => [
                50 => $l['paper'], 100 => $l['sunken'], 200 => $l['line'], 300 => self::between($l['line'], $l['line-strong'], 0.4),
                400 => $d['ink-soft'], 500 => self::between($l['line-strong'], $l['ink-soft'], 0.6), 600 => $l['ink-soft'],
                700 => self::between($l['ink-soft'], $d['line'], 0.55), 800 => $d['line'], 900 => $d['card'], 950 => $d['paper'],
            ],
            'primary' => [
                50 => $l['basil-50'], 100 => $l['basil-100'], 200 => $d['on-primary-soft'], 300 => $d['primary-hover'], 400 => $d['primary'],
                500 => $l['basil-500'], 600 => $l['primary'], 700 => self::between($l['primary'], $l['primary-hover'], 0.5),
                800 => $l['primary-hover'], 900 => $d['primary-soft'], 950 => $d['on-primary'],
            ],
            'danger' => [400 => $d['danger'], 600 => $l['danger'], 700 => $l['danger-hover']] + ColorScale::generate($l['danger']),
            'warning' => [400 => $d['accent'], 500 => $l['accent']] + ColorScale::generate($l['accent']),
            'success' => [400 => $d['primary'], 600 => $l['primary']] + ColorScale::generate($l['basil-500']),
            'info' => [400 => $d['chart-c'], 500 => $l['chart-c']] + ColorScale::generate($l['chart-c']),
        ];
    }

    private static function between(string $first, string $second, float $share): string
    {
        $a = Color::fromHex($first);
        $b = Color::fromHex($second);

        return Color::fromOklch($a->lightness + ($b->lightness - $a->lightness) * $share, $a->chroma + ($b->chroma - $a->chroma) * $share, $b->hue)->hex;
    }
}
