<?php

declare(strict_types=1);

use App\Support\Design\Contrast;
use App\Support\Design\DesignTokens;
use App\Support\Design\FilamentPalette;

it('takes every Filament colour from the tokens', function (): void {
    $tokens = DesignTokens::load(dirname(__DIR__, 2).'/resources/css/tokens.css');
    $palette = FilamentPalette::from($tokens);

    expect($palette['primary'][600])->toBe($tokens->light['primary'])
        ->and($palette['primary'][400])->toBe($tokens->dark['primary'])
        ->and($palette['gray'][50])->toBe($tokens->light['paper'])
        ->and($palette['gray'][900])->toBe($tokens->dark['card'])
        ->and($palette['danger'][600])->toBe($tokens->light['danger']);

    foreach ($palette as $name => $scale) {
        ksort($scale);
        expect(array_keys($scale))->toBe([50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950], $name);
    }
});

it('keeps Filament secondary text readable in both themes', function (): void {
    $gray = FilamentPalette::from(DesignTokens::load(dirname(__DIR__, 2).'/resources/css/tokens.css'))['gray'];

    expect(Contrast::ratio($gray[500], '#ffffff'))->toBeGreaterThanOrEqual(4.5)
        ->and(Contrast::ratio($gray[500], $gray[50]))->toBeGreaterThanOrEqual(4.5)
        ->and(Contrast::ratio($gray[400], $gray[900]))->toBeGreaterThanOrEqual(4.5);
});
