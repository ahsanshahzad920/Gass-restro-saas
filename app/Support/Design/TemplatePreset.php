<?php

declare(strict_types=1);

namespace App\Support\Design;

use App\Enums\CornerStyle;
use App\Enums\MenuCardStyle;
use App\Enums\SiteFont;
use InvalidArgumentException;

/** The token half of a restaurant template. The other half is its own set of Blade layouts. */
final readonly class TemplatePreset
{
    private const array SURFACES = ['paper', 'card', 'sunken', 'line', 'line-strong', 'ink', 'ink-soft'];

    /** @param array<string, string> $surfaces */
    private function __construct(
        public string $key,
        public SiteFont $display,
        public SiteFont $body,
        public CornerStyle $corners,
        public MenuCardStyle $card,
        public string $shadow,
        public array $surfaces,
        public string $primary,
        public string $accent,
    ) {}

    public static function named(string $key): self
    {
        $config = config("site-presets.{$key}");

        return is_array($config) ? self::fromArray($key, $config) : throw new InvalidArgumentException("Unknown template preset [{$key}].");
    }

    /** @param array<string, mixed> $config */
    public static function fromArray(string $key, array $config): self
    {
        $surfaces = [];

        foreach (self::SURFACES as $name) {
            $surfaces[$name] = Color::fromHex((string) ($config['surfaces'][$name] ?? ''))->hex;
        }

        return new self(
            $key,
            SiteFont::from($config['display']),
            SiteFont::from($config['body']),
            CornerStyle::from($config['corners']),
            MenuCardStyle::from($config['card']),
            $config['shadow'] === 'flat' ? 'none' : '0 1px 2px rgb(0 0 0 / 0.05), 0 12px 30px -14px rgb(0 0 0 / 0.18)',
            $surfaces,
            Color::fromHex($config['primary'])->hex,
            Color::fromHex($config['accent'])->hex,
        );
    }
}
