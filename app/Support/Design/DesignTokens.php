<?php

declare(strict_types=1);

namespace App\Support\Design;

use RuntimeException;

/** Reads the colour tokens from resources/css/tokens.css, so nothing has to repeat them. */
final readonly class DesignTokens
{
    /** Text and the surfaces it appears on. WCAG AA asks for 4.5:1. */
    public const array TEXT_PAIRS = [
        ['ink', 'paper'], ['ink', 'card'], ['ink', 'sunken'],
        ['ink-soft', 'paper'], ['ink-soft', 'card'], ['ink-soft', 'sunken'],
        ['primary', 'paper'], ['primary', 'card'], ['primary', 'sunken'],
        ['danger', 'paper'], ['danger', 'card'],
        ['on-primary', 'primary'], ['on-primary', 'primary-hover'], ['on-primary-soft', 'primary-soft'],
        ['primary-ink', 'paper'], ['primary-ink', 'card'], ['primary-ink', 'sunken'],
        ['accent-ink', 'paper'], ['accent-ink', 'card'], ['accent-ink', 'sunken'],
        ['on-accent', 'accent'], ['on-accent', 'accent-hover'], ['on-accent-soft', 'accent-soft'],
        ['on-danger', 'danger'], ['on-danger', 'danger-hover'], ['on-danger-soft', 'danger-soft'],
    ];

    /** Control borders and focus rings. WCAG AA asks for 3:1. */
    public const array GRAPHIC_PAIRS = [
        ['line-strong', 'paper'], ['line-strong', 'card'],
        ['focus', 'paper'], ['focus', 'card'], ['focus', 'sunken'],
        ['chart-a', 'card'], ['chart-b', 'card'], ['chart-c', 'card'], ['chart-d', 'card'], ['chart-rest', 'card'],
    ];

    private function __construct(
        /** @var array<string, string> */
        public array $light,
        /** @var array<string, string> */
        public array $dark,
    ) {}

    public static function load(?string $path = null): self
    {
        $css = (string) file_get_contents($path ?? resource_path('css/tokens.css'));

        if (preg_match('/@theme static\s*\{(.*?)\n\}/s', $css, $theme) !== 1 || preg_match("/\[data-theme='dark'\],\s*\.dark\s*\{(.*?)\n\}/s", $css, $dark) !== 1) {
            throw new RuntimeException('tokens.css has no @theme or dark block.');
        }

        $light = self::colours($theme[1]);

        return new self($light, array_merge($light, self::colours($dark[1])));
    }

    /** @return array<string, array<string, string>> */
    public function scales(): array
    {
        $scales = [];

        foreach ($this->light as $name => $hex) {
            if (preg_match('/^([a-z]+)-(\d+)$/', $name, $match) === 1) {
                $scales[$match[1]][$match[2]] = $hex;
            }
        }

        return $scales;
    }

    /** @return array<string, string> */
    private static function colours(string $block): array
    {
        preg_match_all('/--color-([a-z0-9-]+):\s*(#[0-9a-f]{6});/i', $block, $matches);

        return array_combine($matches[1], array_map(strtolower(...), $matches[2]));
    }
}
