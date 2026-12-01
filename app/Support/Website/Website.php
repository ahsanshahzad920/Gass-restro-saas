<?php

declare(strict_types=1);

namespace App\Support\Website;

use App\Models\Tenant;
use App\Models\TenantSite;
use App\Support\Design\BrandPalette;
use App\Support\Design\Color;
use App\Support\Tenancy\HostResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * The restaurant's public website: which theme is showing, which sections, in what order, with
 * which brand colours and fonts. Content is stored once per restaurant and shared by every theme;
 * a section the active theme does not support stays saved, just hidden.
 */
final class Website
{
    public const string DEFAULT_THEME = 'masala';

    public const array SECTIONS = [
        'top_bar', 'header', 'hero', 'categories', 'about', 'featured_slider', 'promo_banners', 'product_slider',
        'product_tabs', 'price_list', 'special_offers', 'team', 'testimonials', 'blog', 'reservation_map', 'newsletter', 'footer',
    ];

    /** Rendered by the layout, not in the page body; header and footer are always on. */
    public const array LAYOUT_SECTIONS = ['top_bar', 'header', 'footer'];

    /** Free Google Fonts a restaurant can pick for headings and body text. */
    public const array FONTS = [
        'Merriweather' => 'serif', 'Playfair Display' => 'serif', 'Lora' => 'serif', 'DM Serif Display' => 'serif',
        'Outfit' => 'sans-serif', 'Poppins' => 'sans-serif', 'DM Sans' => 'sans-serif', 'Nunito' => 'sans-serif',
    ];

    /** Keys of the website settings JSON. */
    public const array SETTINGS = [
        'email', 'phone', 'address', 'delivery_note', 'promo_text', 'whatsapp', 'maps_key', 'map_query',
        'analytics_id', 'seo_title', 'seo_description', 'years', 'video_url', 'storage_mb',
    ];

    public function __construct(private readonly ThemeRegistry $themes) {}

    public function site(): TenantSite
    {
        return TenantSite::query()->firstOrCreate([]);
    }

    public function enabled(): bool
    {
        return (bool) TenantSite::query()->value('is_published');
    }

    /** The theme to render: a signed staff preview link wins, then the active theme. */
    public function theme(?TenantSite $site = null): Theme
    {
        $preview = request()->query('preview_theme');

        if (is_string($preview) && $this->themes->find($preview) !== null && request()->hasValidSignature()) {
            return $this->themes->get($preview);
        }

        return $this->themes->get(($site ?? $this->site())->theme_key);
    }

    public function previewing(): bool
    {
        return request()->has('preview_theme') && request()->hasValidSignature();
    }

    /** A one-hour signed link to the restaurant's home page in another theme. Made only for its staff. */
    public function previewLink(Tenant $tenant, Theme $theme): string
    {
        URL::forceRootUrl(rtrim($tenant->url(), '/'));

        try {
            return URL::temporarySignedRoute('tenant.home', now()->addHour(), ['preview_theme' => $theme->key]);
        } finally {
            URL::forceRootUrl(null);
        }
    }

    /**
     * Every section in the saved order, with defaults for sections never saved.
     *
     * @return list<array{key: string, visible: bool, heading: array<string, string>, subheading: array<string, string>}>
     */
    public function sectionRows(?TenantSite $site = null): array
    {
        $saved = [];
        foreach ((array) (($site ?? $this->site())->sections ?? []) as $row) {
            if (is_array($row) && in_array($row['key'] ?? null, self::SECTIONS, true)) {
                $saved[$row['key']] = [
                    'key' => (string) $row['key'],
                    'visible' => (bool) ($row['visible'] ?? true),
                    'heading' => array_filter((array) ($row['heading'] ?? []), is_string(...)),
                    'subheading' => array_filter((array) ($row['subheading'] ?? []), is_string(...)),
                ];
            }
        }

        foreach (self::SECTIONS as $key) {
            $saved[$key] ??= ['key' => $key, 'visible' => true, 'heading' => [], 'subheading' => []];
        }

        return array_values($saved);
    }

    /**
     * Body sections this theme shows, in order.
     *
     * @return list<array{key: string, visible: bool, heading: array<string, string>, subheading: array<string, string>}>
     */
    public function sections(Theme $theme, ?TenantSite $site = null): array
    {
        return array_values(array_filter(
            $this->sectionRows($site),
            fn (array $row): bool => $row['visible'] && $theme->supports($row['key']) && ! in_array($row['key'], self::LAYOUT_SECTIONS, true),
        ));
    }

    public function shows(Theme $theme, string $section, ?TenantSite $site = null): bool
    {
        foreach ($this->sectionRows($site) as $row) {
            if ($row['key'] === $section) {
                return $theme->supports($section) && ($row['visible'] || in_array($section, ['header', 'footer'], true));
            }
        }

        return false;
    }

    /** A section's own heading in the current language, else the theme's wording. */
    public function heading(string $section, string $fallback, string $field = 'heading', ?TenantSite $site = null): string
    {
        foreach ($this->sectionRows($site) as $row) {
            if ($row['key'] === $section) {
                $texts = $row[$field === 'subheading' ? 'subheading' : 'heading'];

                return $texts[app()->getLocale()] ?? $texts[(string) (tenant()->locale ?? 'en')] ?? $fallback;
            }
        }

        return $fallback;
    }

    /**
     * Theme defaults with the restaurant's own choices on top.
     *
     * @return array{primary: string, accent: string, background: string, ink: string, heading_font: string, body_font: string, radius: string}
     */
    public function branding(Theme $theme, ?TenantSite $site = null): array
    {
        $chosen = (array) (($site ?? $this->site())->branding ?? []);
        $d = $theme->defaults;
        $hex = fn (string $name, string $default): string => is_string($chosen[$name] ?? null) && Color::isHex($chosen[$name]) ? $chosen[$name] : $default;
        $font = fn (string $name, string $default): string => array_key_exists((string) ($chosen[$name] ?? ''), self::FONTS) ? (string) $chosen[$name] : $default;

        return [
            'primary' => $hex('primary', $d['primary'] ?? '#c8a06a'),
            'accent' => $hex('accent', $d['accent'] ?? '#d9692b'),
            'background' => $hex('background', $d['background'] ?? '#ffffff'),
            'ink' => $d['ink'] ?? '#1f1a17',
            'heading_font' => $font('heading_font', $d['heading_font'] ?? 'Merriweather'),
            'body_font' => $font('body_font', $d['body_font'] ?? 'Outfit'),
            'radius' => $d['radius'] ?? '12px',
        ];
    }

    /** CSS variables of the theme and brand. Safe to print: every value is a checked hex or a fixed name. */
    public function css(Theme $theme, ?TenantSite $site = null): string
    {
        $b = $this->branding($theme, $site);
        $surfaces = $theme->surfaces + ['paper' => $b['background'], 'card' => '#ffffff', 'sunken' => '#f3f0ec', 'line' => '#e6e0d8', 'line-strong' => '#8a7f74', 'ink' => $b['ink'], 'ink-soft' => '#5b5149'];
        $surfaces['paper'] = $b['background'];
        $palette = BrandPalette::build($b['primary'], $b['accent'], $surfaces);
        $vars = [
            '--ws-primary' => $b['primary'], '--ws-accent' => $b['accent'], '--ws-bg' => $b['background'], '--ws-ink' => $b['ink'],
            '--ws-radius' => $b['radius'],
            '--ws-font-heading' => "'{$b['heading_font']}', ".self::FONTS[$b['heading_font']],
            '--ws-font-body' => "'{$b['body_font']}', ".self::FONTS[$b['body_font']],
            '--font-display' => "'{$b['heading_font']}', ".self::FONTS[$b['heading_font']],
            '--font-sans' => "'{$b['body_font']}', ".self::FONTS[$b['body_font']],
        ];
        foreach ([...$surfaces, ...$palette->tokens] as $name => $value) {
            $vars["--color-{$name}"] = $value;
        }

        return ':root{'.implode(';', array_map(fn (string $k, string $v): string => "{$k}:{$v}", array_keys($vars), $vars)).'}';
    }

    public function fontsHref(Theme $theme, ?TenantSite $site = null): string
    {
        $b = $this->branding($theme, $site);
        $families = array_map(fn (string $f): string => 'family='.str_replace(' ', '+', $f).':wght@400;600;700', array_unique([$b['heading_font'], $b['body_font']]));

        return 'https://fonts.googleapis.com/css2?'.implode('&', $families).'&display=swap';
    }

    public function setting(string $key, ?TenantSite $site = null): ?string
    {
        $value = (($site ?? $this->site())->settings ?? [])[$key] ?? null;

        return is_scalar($value) && (string) $value !== '' ? (string) $value : null;
    }

    /**
     * The themed "not found" page for a restaurant whose website is on; null leaves the default page.
     * Unknown addresses never reach tenancy middleware, so the host is resolved here.
     */
    public static function notFound(Request $request): ?Response
    {
        if ($request->expectsJson() || $request->is('api/*', 'manage/*', 'livewire*')) {
            return null;
        }

        $hosts = app(HostResolver::class);
        $tenant = tenant() ?? ($hosts->isCentral($request->getHost()) ? null : $hosts->resolve($request->getHost()));
        if (! $tenant instanceof Tenant) {
            return null;
        }

        try {
            return $tenant->run(function () use ($request): ?Response {
                $website = app(self::class);
                $site = TenantSite::query()->first();
                if ($site === null || ! $site->is_published) {
                    return null;
                }
                app()->setLocale(is_string($l = $request->hasSession() ? $request->session()->get('site.locale') : null) ? $l : app()->getLocale());
                View::share(['site' => $site, 'theme' => $website->theme($site), 'website' => $website, 'catalog' => app(Catalog::class)]);

                return response()->view('website.pages.404', ['pageTitle' => __('Page not found')], 404);
            });
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /** Content changed: older cached pages of this restaurant are never served again. */
    public static function bump(): void
    {
        if (tenant() !== null) {
            TenantSite::query()->increment('content_version');
        }
    }

    public function cacheKey(Theme $theme, string $path, ?TenantSite $site = null): string
    {
        $site ??= $this->site();

        return 'website:'.$site->tenant_id.':'.$site->content_version.':'.$theme->key.':'.app()->getLocale().':'.sha1($path);
    }
}
