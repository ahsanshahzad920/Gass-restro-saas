<?php

declare(strict_types=1);

namespace App\Support\Design;

/**
 * Turns two picked colours into the semantic tokens of a public site.
 *
 * Every result meets WCAG AA on the given surfaces. A colour that does not is moved in lightness
 * only, so it stays the restaurant's own hue, and the change is reported.
 */
final readonly class BrandPalette
{
    private const float TEXT = 4.5;

    private const float GRAPHIC = 3.0;

    /**
     * @param  array<string, string>  $tokens
     * @param  array<string, array{requested: string, used: string}>  $adjustments
     */
    private function __construct(public array $tokens, public array $adjustments) {}

    /** @param array<string, string> $surfaces paper, card, sunken and ink */
    public static function build(string $primary, string $accent, array $surfaces): self
    {
        $grounds = [$surfaces['paper'], $surfaces['card'], $surfaces['sunken']];
        $tokens = [];
        $adjustments = [];

        foreach (['primary' => [$primary, self::GRAPHIC], 'accent' => [$accent, 0.0]] as $name => [$picked, $needed]) {
            $fill = self::fill(Color::fromHex($picked), $surfaces['ink'], $grounds, $needed);
            $on = self::readable($fill, $surfaces['ink']);
            $scale = ColorScale::generate($fill->hex);

            if ($fill->hex !== strtolower($picked)) {
                $adjustments[$name] = ['requested' => strtolower($picked), 'used' => $fill->hex];
            }

            $tokens[$name] = $fill->hex;
            $tokens["{$name}-hover"] = self::hover($fill, $on)->hex;
            $tokens["on-{$name}"] = $on;
            $tokens["{$name}-ink"] = self::darkenUntil($fill, fn (Color $c): bool => self::clears($c, $grounds, self::TEXT))->hex;
            $tokens["{$name}-soft"] = $scale[100];
            $tokens["on-{$name}-soft"] = self::darkenUntil(Color::fromHex($scale[800]), fn (Color $c): bool => $c->contrastWith($scale[100]) >= self::TEXT)->hex;
        }

        $tokens['focus'] = $surfaces['ink'];

        return new self($tokens, $adjustments);
    }

    /** @param list<string> $grounds */
    private static function fill(Color $picked, string $ink, array $grounds, float $needed): Color
    {
        return self::darkenUntil($picked, fn (Color $c): bool => self::clears($c, $grounds, $needed)
            && max($c->contrastWith('#ffffff'), $c->contrastWith($ink)) >= self::TEXT);
    }

    private static function readable(Color $fill, string $ink): string
    {
        return $fill->contrastWith('#ffffff') >= $fill->contrastWith($ink) ? '#ffffff' : $ink;
    }

    /** Away from the text colour, so the label only gets easier to read. */
    private static function hover(Color $fill, string $on): Color
    {
        return $fill->withLightness($fill->lightness + ($on === '#ffffff' ? -0.07 : 0.05));
    }

    /** @param callable(Color): bool $passes */
    private static function darkenUntil(Color $color, callable $passes): Color
    {
        for ($lightness = $color->lightness; ! $passes($color) && $lightness > 0; $lightness -= 0.005) {
            $color = $color->withLightness($lightness);
        }

        return $color;
    }

    /** @param list<string> $grounds */
    private static function clears(Color $color, array $grounds, float $ratio): bool
    {
        foreach ($grounds as $ground) {
            if ($color->contrastWith($ground) < $ratio) {
                return false;
            }
        }

        return true;
    }
}
