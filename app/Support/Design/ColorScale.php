<?php

declare(strict_types=1);

namespace App\Support\Design;

/** A full shade scale from one picked colour. The picked colour itself keeps its exact value. */
final class ColorScale
{
    private const array LIGHTNESS = [
        50 => 0.975, 100 => 0.945, 200 => 0.89, 300 => 0.82, 400 => 0.73, 500 => 0.64,
        600 => 0.555, 700 => 0.47, 800 => 0.39, 900 => 0.315, 950 => 0.235,
    ];

    /** Tints and deep shades carry less colour, or they look dirty. */
    private const array CHROMA = [
        50 => 0.14, 100 => 0.26, 200 => 0.48, 300 => 0.72, 400 => 0.9, 500 => 1.0,
        600 => 1.0, 700 => 0.94, 800 => 0.82, 900 => 0.68, 950 => 0.5,
    ];

    /** @return array<int, string> */
    public static function generate(string $hex): array
    {
        $base = Color::fromHex($hex);
        $anchor = self::nearestStep($base);
        $scale = [];

        foreach (self::LIGHTNESS as $step => $lightness) {
            $scale[$step] = $step === $anchor
                ? $base->hex
                : Color::fromOklch($lightness, $base->chroma * self::CHROMA[$step] / self::CHROMA[$anchor], $base->hue)->hex;
        }

        return $scale;
    }

    private static function nearestStep(Color $base): int
    {
        $nearest = 500;

        foreach (self::LIGHTNESS as $step => $lightness) {
            if (abs($lightness - $base->lightness) < abs(self::LIGHTNESS[$nearest] - $base->lightness)) {
                $nearest = $step;
            }
        }

        return $nearest;
    }
}
