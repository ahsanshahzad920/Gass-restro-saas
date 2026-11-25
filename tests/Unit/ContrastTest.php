<?php

declare(strict_types=1);

use App\Support\Design\Contrast;
use App\Support\Design\DesignTokens;

function designTokens(): DesignTokens
{
    return DesignTokens::load(dirname(__DIR__, 2).'/resources/css/tokens.css');
}

it('measures contrast like WCAG does', function (): void {
    expect(Contrast::ratio('#000000', '#ffffff'))->toEqualWithDelta(21.0, 0.01)
        ->and(Contrast::ratio('#777777', '#ffffff'))->toEqualWithDelta(4.48, 0.01)
        ->and(Contrast::ratio('#ffffff', '#ffffff'))->toEqualWithDelta(1.0, 0.001);
});

it('meets AA for text in both themes', function (string $theme): void {
    $colours = designTokens()->{$theme};

    foreach (DesignTokens::TEXT_PAIRS as [$front, $back]) {
        expect(Contrast::ratio($colours[$front], $colours[$back]))->toBeGreaterThanOrEqual(4.5, "{$theme}: {$front} on {$back}");
    }
})->with(['light', 'dark']);

it('meets AA for borders and focus rings in both themes', function (string $theme): void {
    $colours = designTokens()->{$theme};

    foreach (DesignTokens::GRAPHIC_PAIRS as [$front, $back]) {
        expect(Contrast::ratio($colours[$front], $colours[$back]))->toBeGreaterThanOrEqual(3.0, "{$theme}: {$front} on {$back}");
    }
})->with(['light', 'dark']);

it('defines every semantic colour in both themes', function (): void {
    $tokens = designTokens();
    $semantic = array_filter(array_keys($tokens->light), fn (string $name): bool => preg_match('/-\d+$/', $name) !== 1);
    $css = (string) file_get_contents(dirname(__DIR__, 2).'/resources/css/tokens.css');
    $dark = substr($css, (int) strpos($css, "[data-theme='dark']"));

    foreach ($semantic as $name) {
        expect($dark)->toContain("--color-{$name}:");
    }
});
