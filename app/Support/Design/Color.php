<?php

declare(strict_types=1);

namespace App\Support\Design;

use InvalidArgumentException;

/** An sRGB colour with OKLCH access. OKLCH keeps the hue recognisable while lightness changes. */
final readonly class Color
{
    public function __construct(public float $lightness, public float $chroma, public float $hue, public string $hex) {}

    public static function isHex(string $value): bool
    {
        return preg_match('/^#[0-9a-f]{6}$/i', $value) === 1;
    }

    public static function fromHex(string $hex): self
    {
        if (! self::isHex($hex)) {
            throw new InvalidArgumentException("Invalid colour [{$hex}]. Use six hex digits, such as #1a5a3e.");
        }

        [$r, $g, $b] = array_map(
            fn (string $pair): float => self::toLinear(hexdec($pair) / 255),
            str_split(substr($hex, 1), 2),
        );

        $l = (0.4122214708 * $r + 0.5363325363 * $g + 0.0514459929 * $b) ** (1 / 3);
        $m = (0.2119034982 * $r + 0.6806995451 * $g + 0.1073969566 * $b) ** (1 / 3);
        $s = (0.0883024619 * $r + 0.2817188376 * $g + 0.6299787005 * $b) ** (1 / 3);

        $a = 1.9779984951 * $l - 2.4285922050 * $m + 0.4505937099 * $s;
        $bb = 0.0259040371 * $l + 0.7827717662 * $m - 0.8086757660 * $s;

        return new self(
            0.2104542553 * $l + 0.7936177850 * $m - 0.0040720468 * $s,
            sqrt($a ** 2 + $bb ** 2),
            fmod(rad2deg(atan2($bb, $a)) + 360, 360),
            strtolower($hex),
        );
    }

    /** The nearest displayable colour: chroma gives way before lightness or hue. */
    public static function fromOklch(float $lightness, float $chroma, float $hue): self
    {
        $lightness = max(0.0, min(1.0, $lightness));
        $low = 0.0;
        $high = max(0.0, $chroma);

        if (! self::inGamut(self::toRgb($lightness, $high, $hue))) {
            for ($i = 0; $i < 18; $i++) {
                $middle = ($low + $high) / 2;
                self::inGamut(self::toRgb($lightness, $middle, $hue)) ? $low = $middle : $high = $middle;
            }

            $high = $low;
        }

        $hex = '#';

        foreach (self::toRgb($lightness, $high, $hue) as $channel) {
            $hex .= str_pad(dechex((int) round(max(0.0, min(1.0, $channel)) * 255)), 2, '0', STR_PAD_LEFT);
        }

        return self::fromHex($hex);
    }

    public function withLightness(float $lightness): self
    {
        return self::fromOklch($lightness, $this->chroma, $this->hue);
    }

    public function contrastWith(string $hex): float
    {
        return Contrast::ratio($this->hex, $hex);
    }

    /** @return array{float, float, float} */
    private static function toRgb(float $lightness, float $chroma, float $hue): array
    {
        $a = $chroma * cos(deg2rad($hue));
        $b = $chroma * sin(deg2rad($hue));

        $l = ($lightness + 0.3963377774 * $a + 0.2158037573 * $b) ** 3;
        $m = ($lightness - 0.1055613458 * $a - 0.0638541728 * $b) ** 3;
        $s = ($lightness - 0.0894841775 * $a - 1.2914855480 * $b) ** 3;

        return [
            self::toGamma(4.0767416621 * $l - 3.3077115913 * $m + 0.2309699292 * $s),
            self::toGamma(-1.2684380046 * $l + 2.6097574011 * $m - 0.3413193965 * $s),
            self::toGamma(-0.0041960863 * $l - 0.7034186147 * $m + 1.7076147010 * $s),
        ];
    }

    /** @param array{float, float, float} $rgb */
    private static function inGamut(array $rgb): bool
    {
        return min($rgb) >= -0.0005 && max($rgb) <= 1.0005;
    }

    private static function toLinear(float $value): float
    {
        return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
    }

    private static function toGamma(float $value): float
    {
        return $value <= 0.0031308 ? $value * 12.92 : 1.055 * ($value ** (1 / 2.4)) - 0.055;
    }
}
