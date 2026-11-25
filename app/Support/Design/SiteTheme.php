<?php

declare(strict_types=1);

namespace App\Support\Design;

use App\Enums\UrduFont;
use App\Models\Tenant;
use App\Models\TenantSite;

/**
 * Tokens of one public site: the template preset, then the restaurant's own choices on top.
 * Uses the same token names as the dashboards, so shared components work in both.
 */
final readonly class SiteTheme
{
    /**
     * @param  array<string, string>  $tokens
     * @param  array<string, array{requested: string, used: string}>  $adjustments
     */
    private function __construct(public TemplatePreset $preset, public array $tokens, public array $adjustments, public UrduFont $urdu) {}

    /** @param array<string, mixed> $choices primary, accent and urdu_font */
    public static function resolve(TemplatePreset $preset, array $choices = []): self
    {
        $pick = fn (string $name, string $default): string => is_string($choices[$name] ?? null) && Color::isHex($choices[$name]) ? $choices[$name] : $default;
        $urdu = UrduFont::tryFrom((string) ($choices['urdu_font'] ?? '')) ?? UrduFont::Nastaliq;
        $palette = BrandPalette::build($pick('primary', $preset->primary), $pick('accent', $preset->accent), $preset->surfaces);
        $radii = $preset->corners->radii();
        $tokens = [];

        foreach ([...$preset->surfaces, ...$palette->tokens] as $name => $hex) {
            $tokens["--color-{$name}"] = $hex;
        }

        return new self($preset, $tokens + [
            '--font-display' => $preset->display->stack(),
            '--font-sans' => $preset->body->stack(),
            '--font-urdu' => $urdu->stack(),
            '--leading-urdu' => $urdu->lineHeight(),
            '--radius-control' => $radii['control'],
            '--radius-card' => $radii['card'],
            '--shadow-card' => $preset->shadow,
        ], $palette->adjustments, $urdu);
    }

    /** Needs the restaurant to be active. */
    public static function for(Tenant $tenant): self
    {
        $choices = TenantSite::query()->first()?->theme;
        $preset = $tenant->template->key ?? 'default';

        return self::resolve(TemplatePreset::named(config("site-presets.{$preset}") === null ? 'default' : $preset), $choices ?? []);
    }

    /** Safe to print: every value is generated here or chosen from a fixed list. */
    public function css(string $selector = ':root'): string
    {
        $lines = array_map(fn (string $name, string $value): string => "{$name}:{$value}", array_keys($this->tokens), $this->tokens);

        return $selector.'{'.implode(';', $lines).'}';
    }
}
