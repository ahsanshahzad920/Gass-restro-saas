<?php

declare(strict_types=1);

use App\Support\Design\BrandPalette;
use App\Support\Design\Color;
use App\Support\Design\ColorScale;
use App\Support\Design\Contrast;
use App\Support\Design\TemplatePreset;

/** @return array<string, array<string, mixed>> */
function presetConfig(): array
{
    return require dirname(__DIR__, 2).'/config/site-presets.php';
}

it('converts to OKLCH and back exactly', function (string $hex): void {
    $color = Color::fromHex($hex);

    expect(Color::fromOklch($color->lightness, $color->chroma, $color->hue)->hex)->toBe($hex);
})->with(['#000000', '#ffffff', '#1a5a3e', '#f3a51c', '#a5244f', '#0000ff', '#ffff00', '#7f7f7f']);

it('matches published OKLCH values', function (): void {
    $red = Color::fromHex('#ff0000');

    expect($red->lightness)->toEqualWithDelta(0.628, 0.001)->and($red->chroma)->toEqualWithDelta(0.2577, 0.001)->and($red->hue)->toEqualWithDelta(29.23, 0.05);
});

it('rejects anything that is not six hex digits', function (string $value): void {
    Color::fromHex($value);
})->with(['red', '#fff', '#12345g', '', '#1234567', 'url(x)', '#ffffff;}body{display:none'])->throws(InvalidArgumentException::class);

it('builds an ordered scale that keeps the picked colour', function (string $hex): void {
    $scale = ColorScale::generate($hex);
    $lightness = array_map(fn (string $h): float => Color::fromHex($h)->lightness, array_values($scale));
    $sorted = $lightness;
    rsort($sorted);

    expect($scale)->toHaveCount(11)->toContain(strtolower($hex))->and($lightness)->toBe($sorted);
})->with(['#c8102e', '#0057b8', '#ffc72c', '#6f263d', '#00a651', '#222222', '#E0E0E0']);

it('makes every brand colour readable, on every preset', function (): void {
    $surfaces = array_map(fn (array $config, string $key): array => TemplatePreset::fromArray($key, $config)->surfaces, presetConfig(), array_keys(presetConfig()));
    $picks = ['#ffffff', '#000000', '#ffff00', '#00ffff', '#ff00ff', '#ff0000', '#00ff00', '#0000ff', '#808080', '#767676', '#fefefe', '#ffd1dc', '#ffa500', '#7fffd4'];

    // Plus a reproducible sample across the whole colour space.
    for ($i = 0; $i < 150; $i++) {
        $picks[] = '#'.substr(md5("brand-{$i}"), 0, 6);
    }

    foreach ($surfaces as $on) {
        foreach ($picks as $i => $pick) {
            $t = BrandPalette::build($pick, $picks[($i + 7) % count($picks)], $on)->tokens;

            foreach (['primary', 'accent'] as $name) {
                expect(Contrast::ratio($t["on-{$name}"], $t[$name]))->toBeGreaterThanOrEqual(4.5, "{$pick}: on-{$name}")
                    ->and(Contrast::ratio($t["on-{$name}"], $t["{$name}-hover"]))->toBeGreaterThanOrEqual(4.5, "{$pick}: {$name}-hover")
                    ->and(Contrast::ratio($t["on-{$name}-soft"], $t["{$name}-soft"]))->toBeGreaterThanOrEqual(4.5, "{$pick}: {$name}-soft");

                foreach (['paper', 'card', 'sunken'] as $ground) {
                    expect(Contrast::ratio($t["{$name}-ink"], $on[$ground]))->toBeGreaterThanOrEqual(4.5, "{$pick}: {$name}-ink on {$ground}");
                }
            }

            foreach (['paper', 'card', 'sunken'] as $ground) {
                expect(Contrast::ratio($t['primary'], $on[$ground]))->toBeGreaterThanOrEqual(3.0, "{$pick}: primary on {$ground}");
            }
        }
    }
});

it('keeps the hue and says what it changed', function (): void {
    $surfaces = TemplatePreset::fromArray('default', presetConfig()['default'])->surfaces;
    $yellow = BrandPalette::build('#ffe600', '#f3a51c', $surfaces);

    expect($yellow->adjustments)->toHaveKey('primary')->not->toHaveKey('accent')
        ->and($yellow->adjustments['primary']['requested'])->toBe('#ffe600')
        ->and(Color::fromHex($yellow->tokens['primary'])->hue)->toEqualWithDelta(Color::fromHex('#ffe600')->hue, 4.0);

    expect(BrandPalette::build('#1a5a3e', '#f3a51c', $surfaces)->adjustments)->toBe([]);
});

it('picks dark or white text by which reads better', function (): void {
    $surfaces = TemplatePreset::fromArray('default', presetConfig()['default'])->surfaces;

    expect(BrandPalette::build('#1a5a3e', '#f3a51c', $surfaces)->tokens)->toMatchArray(['on-primary' => '#ffffff', 'on-accent' => $surfaces['ink']]);
});

it('keeps every preset readable by itself', function (string $key): void {
    $s = TemplatePreset::fromArray($key, presetConfig()[$key])->surfaces;

    foreach (['paper', 'card', 'sunken'] as $ground) {
        expect(Contrast::ratio($s['ink'], $s[$ground]))->toBeGreaterThanOrEqual(7.0, "{$key} ink on {$ground}")
            ->and(Contrast::ratio($s['ink-soft'], $s[$ground]))->toBeGreaterThanOrEqual(4.5, "{$key} ink-soft on {$ground}")
            ->and(Contrast::ratio($s['line-strong'], $s[$ground]))->toBeGreaterThanOrEqual(3.0, "{$key} line-strong on {$ground}");
    }
})->with(array_keys(presetConfig()));
