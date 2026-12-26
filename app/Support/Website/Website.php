<?php

declare(strict_types=1);

namespace App\Support\Website;

use App\Models\GalleryImage;
use App\Models\Tenant;
use App\Models\TenantSite;
use App\Support\Design\BrandPalette;
use App\Support\Design\Color;
use App\Support\Tenancy\HostResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * The restaurant's public website: which theme is showing, which sections, in what order, with
 * which brand colours and fonts. Content is stored once per restaurant and shared by every theme;
 * a section the active theme does not support stays saved, just hidden.
 */
final class Website
{
    public const string DEFAULT_THEME = 'heritage';

    public const array SECTIONS = [
        'promo_strip', 'top_bar', 'header', 'hero', 'reorder', 'signature', 'flavour_week', 'combos', 'categories', 'quick_menu', 'menu_grid',
        'build_your_own', 'about', 'story', 'featured_slider', 'promo_banners', 'product_slider', 'product_tabs', 'price_list', 'special_offers', 'spotlight',
        'catering', 'marquee', 'team', 'testimonials', 'reviews', 'social_wall', 'blog', 'reservation_map', 'location_hours', 'newsletter', 'footer',
        // Sports bar & pub: weekly events, timed specials, drinks on tap, the TVs, a photo wall.
        'events', 'specials', 'drinks', 'game_day', 'gallery',
    ];

    /** Rendered by the layout, not in the page body; header and footer are always on. */
    public const array LAYOUT_SECTIONS = ['promo_strip', 'top_bar', 'header', 'footer'];

    /** Free Google Fonts a restaurant can pick for headings and body text. */
    public const array FONTS = [
        'Fraunces' => 'serif', 'Merriweather' => 'serif', 'Playfair Display' => 'serif', 'Lora' => 'serif', 'DM Serif Display' => 'serif',
        'Anton' => 'sans-serif', 'Bebas Neue' => 'sans-serif', 'Inter' => 'sans-serif', 'DM Sans' => 'sans-serif', 'Outfit' => 'sans-serif',
        'Roboto' => 'sans-serif', 'Poppins' => 'sans-serif', 'Nunito' => 'sans-serif',
    ];

    /** Fonts Google serves in one weight only (asking for more fails). */
    public const array SINGLE_WEIGHT = ['Anton', 'Bebas Neue', 'DM Serif Display'];

    /** Heading + body pairs offered in Website › Theme. */
    public const array FONT_PAIRS = [
        'fraunces-inter' => ['Fraunces', 'Inter'], 'fraunces-dm-sans' => ['Fraunces', 'DM Sans'], 'anton-inter' => ['Anton', 'Inter'],
        'bebas-inter' => ['Bebas Neue', 'Inter'], 'playfair-outfit' => ['Playfair Display', 'Outfit'], 'merriweather-outfit' => ['Merriweather', 'Outfit'],
    ];

    /** Keys of the website settings JSON. */
    public const array SETTINGS = [
        'email', 'phone', 'address', 'delivery_note', 'promo_text', 'whatsapp', 'maps_key', 'map_query',
        'analytics_id', 'seo_title', 'seo_description', 'years', 'video_url', 'storage_mb',
        // Theme settings (Website › Theme)
        'hero_headline', 'hero_subtext', 'hero_media', 'enable_3d', 'enable_ai',
        // Conversion
        'google_rating', 'google_reviews', 'google_url', 'ubereats_url', 'doordash_url', 'pickup_minutes', 'tips',
        'promo_strip', 'catering_title', 'catering_text', 'story_title', 'story_1', 'story_2', 'story_3', 'instagram',
        'flavour_item_id', 'flavour_label', 'combo_category_id', 'byo_item_id',
        // Heritage layout
        'about_title', 'about_text', 'about_card_1', 'about_card_2', 'about_card_3', 'footer_about', 'promo_bar_text', 'sale_title',
        // Website › Sections pickers: comma-separated menu item ids (empty special_items = automatic).
        'spotlight_items', 'special_items',
        // Sports bar: the hero video and the party / catering enquiry form.
        'hero_video_on', 'enquiry_on', 'enquiry_email',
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
                $saved[$row['key']] = self::row((string) $row['key'], $row);
            }
        }

        $theme = app(ThemeRegistry::class)->get(($site ?? $this->site())->theme_key);
        foreach ([...$theme->sections, ...self::SECTIONS] as $key) {
            $saved[$key] ??= self::row($key, []);
        }

        return array_values($saved);
    }

    /** Text fields of a section row, one value per language. */
    public const array ROW_TEXTS = ['heading', 'subheading', 'text', 'button', 'button2'];

    /**
     * One section row, cleaned: texts per language, two button links, up to 3 feature cards.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public static function row(string $key, array $row): array
    {
        $texts = fn (mixed $v): array => array_filter((array) $v, fn ($t): bool => is_string($t) && trim($t) !== '');
        $out = ['key' => $key, 'visible' => (bool) ($row['visible'] ?? true)];
        foreach (self::ROW_TEXTS as $field) {
            $out[$field] = $texts($row[$field] ?? []);
        }
        foreach (['link', 'link2'] as $field) {
            $out[$field] = is_string($row[$field] ?? null) ? trim($row[$field]) : '';
        }
        $out['items'] = SectionItems::clean($row['items'] ?? []);
        $out['features'] = array_map(fn (array $f): array => [
            'icon' => is_string($f['icon'] ?? null) && $f['icon'] !== '' ? $f['icon'] : 'sparkles',
            'title' => $texts($f['title'] ?? []),
            'text' => $texts($f['text'] ?? []),
        ], array_slice(array_values(array_filter((array) ($row['features'] ?? []), is_array(...))), 0, 3));

        return $out;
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

    /** A section's own heading (or text, button label) in the current language, else the theme's wording. */
    public function heading(string $section, string $fallback, string $field = 'heading', ?TenantSite $site = null): string
    {
        return self::pick((array) ($this->sectionRow($section, $site)[in_array($field, self::ROW_TEXTS, true) ? $field : 'heading'] ?? [])) ?? $fallback;
    }

    /** @param array<string, string> $texts */
    public static function pick(array $texts): ?string
    {
        return $texts[app()->getLocale()] ?? $texts[(string) (tenant()->locale ?? 'en')] ?? null;
    }

    /** A section's button link, else the fallback URL. */
    public function link(string $section, string $fallback, string $field = 'link', ?TenantSite $site = null): string
    {
        $link = (string) ($this->sectionRow($section, $site)[$field] ?? '');

        return $link !== '' ? $link : $fallback;
    }

    /**
     * Feature cards of a section (About): icon, title, text; the theme's defaults when none are saved.
     *
     * @param  list<array{icon: string, title: string, text: string}>  $defaults
     * @return list<array{icon: string, title: string, text: string}>
     */
    public function features(string $section, array $defaults, ?TenantSite $site = null): array
    {
        $saved = [];
        foreach ((array) ($this->sectionRow($section, $site)['features'] ?? []) as $f) {
            if (($title = self::pick($f['title'])) !== null) {
                $saved[] = ['icon' => $f['icon'], 'title' => $title, 'text' => (string) self::pick($f['text'])];
            }
        }

        return $saved !== [] ? $saved : $defaults;
    }

    /**
     * Images uploaded in Website › Sections (WebP, resized, with responsive sizes).
     *
     * @return list<array{src: string, srcset: string, alt: string}>
     */
    public function images(string $collection, string $conversion = 'card', ?TenantSite $site = null): array
    {
        return ($site ?? $this->site())->getMedia($collection)->map(fn ($m): array => [
            'src' => $m->hasGeneratedConversion($conversion) ? $m->getUrl($conversion) : $m->getUrl(),
            'srcset' => $m->hasGeneratedConversion($conversion) ? (string) $m->getSrcset($conversion) : '',
            'alt' => (string) ($m->getCustomProperty('alt') ?: ''),
        ])->values()->all();
    }

    /**
     * A hero fallback when the owner has set no hero image: the restaurant's own strongest ambience
     * shot (first by the owner's gallery order). Returns src + srcset, or null when the gallery is empty.
     *
     * @return array{src: string, srcset: string}|null
     */
    public function galleryHero(string $conversion = 'web'): ?array
    {
        $photo = GalleryImage::query()->where('is_visible', true)->orderBy('sort')->with('media')->first();
        $src = $photo?->image($conversion);
        if ($src === null || $src === '') {
            return null;
        }
        $media = $photo->getFirstMedia('image');

        return [
            'src' => $src,
            'srcset' => $media !== null && $media->hasGeneratedConversion($conversion) ? (string) $media->getSrcset($conversion) : '',
        ];
    }

    /** @return array<string, mixed> */
    public function sectionRow(string $section, ?TenantSite $site = null): array
    {
        foreach ($this->sectionRows($site) as $row) {
            if ($row['key'] === $section) {
                return $row;
            }
        }

        return [];
    }

    /** Colours a restaurant can change in Website › Appearance; the rest stays with the theme. */
    public const array COLOURS = ['primary', 'accent', 'background', 'alt', 'text', 'heading', 'border'];

    /**
     * Theme defaults (theme.json) with the restaurant's own choices on top. "Reset to theme defaults"
     * simply clears the choices.
     *
     * @return array<string, string>
     */
    public function branding(Theme $theme, ?TenantSite $site = null): array
    {
        $chosen = (array) (($site ?? $this->site())->branding ?? []);
        $d = $theme->defaults + [
            'primary' => '#c8a06a', 'accent' => '#d9692b', 'background' => '#ffffff', 'alt' => '#f8f8f8', 'text' => '#555555',
            'heading' => '#111111', 'border' => '#eaeaea', 'ink' => '#111111', 'heading_font' => 'Merriweather', 'body_font' => 'Outfit',
            'body_weight' => '400', 'radius' => '8px', 'radius_sm' => '6px', 'radius_md' => '8px', 'radius_lg' => '12px',
        ];
        $d['heading_light'] ??= $d['heading'];
        $d['footer'] ??= $d['ink'];
        $d['hero'] ??= $d['ink'];

        foreach (self::COLOURS as $name) {
            if (is_string($chosen[$name] ?? null) && Color::isHex($chosen[$name])) {
                $d[$name] = $chosen[$name];
            }
        }
        foreach (['heading_font', 'body_font'] as $name) {
            if (array_key_exists((string) ($chosen[$name] ?? ''), self::FONTS)) {
                $d[$name] = (string) $chosen[$name];
            }
        }

        return array_map(strval(...), $d);
    }

    /** CSS variables of the theme and brand. Safe to print: every value is a checked hex or comes from theme.json. */
    public function css(Theme $theme, ?TenantSite $site = null): string
    {
        $b = $this->branding($theme, $site);
        $dark = Color::fromHex($b['background'])->contrastWith('#ffffff') > 4.5;
        $surfaces = $theme->surfaces + ['card' => '#ffffff', 'sunken' => $b['alt'], 'line' => $b['border'], 'line-strong' => '#8a8a8a', 'ink' => $b['ink'], 'ink-soft' => $b['text']];
        // The palette needs light grounds to pick readable text tokens; a dark page uses its light sections.
        $surfaces['paper'] = $dark ? $b['alt'] : $b['background'];
        $palette = BrandPalette::build($b['primary'], $b['accent'], $surfaces);
        $heading = "'{$b['heading_font']}', ".self::FONTS[$b['heading_font']];
        $body = "'{$b['body_font']}', ".self::FONTS[$b['body_font']];
        $vars = [
            '--ws-primary' => $b['primary'], '--ws-accent' => $b['accent'], '--ws-bg' => $b['background'], '--ws-alt' => $b['alt'],
            '--ws-text' => $b['text'], '--ws-heading' => $b['heading'], '--ws-heading-light' => $b['heading_light'], '--ws-border' => $b['border'],
            '--ws-ink' => $b['ink'], '--ws-footer' => $b['footer'], '--ws-hero' => $b['hero'],
            '--ws-radius' => $b['radius'], '--ws-radius-sm' => $b['radius_sm'], '--ws-radius-md' => $b['radius_md'], '--ws-radius-lg' => $b['radius_lg'],
            '--ws-font-heading' => $heading, '--ws-font-body' => $body, '--ws-body-weight' => $b['body_weight'],
            '--font-display' => $heading, '--font-sans' => $body,
        ];
        foreach ([...$surfaces, ...$palette->tokens] as $name => $value) {
            $vars["--color-{$name}"] = $value;
        }
        // On a dark theme the browser draws the native date / time picker icon in black, which is
        // invisible on the dark field. Telling those inputs the scheme matches the page flips the icon.
        $vars['--ws-color-scheme'] = $dark ? 'dark' : 'light';

        return ':root{'.implode(';', array_map(fn (string $k, string $v): string => "{$k}:{$v}", array_keys($vars), $vars)).'}'
            .'input.ws-input[type=date],input.ws-input[type=time],input.ws-input[type=datetime-local]{color-scheme:'.($dark ? 'dark' : 'light').'}';
    }

    public function fontsHref(Theme $theme, ?TenantSite $site = null): string
    {
        $b = $this->branding($theme, $site);
        $families = array_map(fn (string $f): string => 'family='.str_replace(' ', '+', $f).(in_array($f, self::SINGLE_WEIGHT, true) ? '' : ':wght@400;500;600;700'), array_unique([$b['heading_font'], $b['body_font']]));

        return 'https://fonts.googleapis.com/css2?'.implode('&', $families).'&display=swap';
    }

    /** A yes/no website setting ('1'/'0'), with its default when never saved. */
    public function flag(string $key, bool $default = true, ?TenantSite $site = null): bool
    {
        $value = (($site ?? $this->site())->settings ?? [])[$key] ?? null;

        return $value === null ? $default : filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    /** Australian restaurants show prices including GST. */
    public static function priceNote(): ?string
    {
        return strtoupper((string) tenant()?->country_code) === 'AU' ? __('incl. GST') : null;
    }

    /** US restaurants offer a tip step at checkout by default; the owner can switch it either way. */
    public function tipsOn(?TenantSite $site = null): bool
    {
        return $this->flag('tips', strtoupper((string) tenant()?->country_code) === 'US', $site);
    }

    /**
     * Home page text: the owner's own (Website → Appearance), else a neutral default built from the
     * restaurant's name and cuisine. Never a theme's demo text (no "desi" copy on an African restaurant).
     */
    public function copy(string $key, ?TenantSite $site = null): string
    {
        $own = $this->setting($key, $site);
        if ($own !== null && $own !== '') {
            return $own;
        }
        $site ??= $this->site();
        $name = (string) tenant()?->getAttribute('name');
        $cuisine = $this->setting('cuisine', $site);
        $tagline = trim((string) $site->tagline);
        $about = trim(strip_tags((string) $site->about));

        return (string) match ($key) {
            'hero_headline' => $cuisine ? __(':cuisine food, made fresh at :name', ['cuisine' => $cuisine, 'name' => $name]) : __('Fresh food, made with care at :name', ['name' => $name]),
            'hero_subtext' => $tagline !== '' ? $tagline : ($cuisine
                ? __('Order your :cuisine favourites for pickup, or book a table.', ['cuisine' => mb_strtolower($cuisine)])
                : __('Order your favourites for pickup, or book a table.')),
            'about_title' => __('The story of :name', ['name' => $name]),
            'about_text' => $about !== '' ? Str::limit($about, 320) : ($cuisine
                ? __(':name cooks :cuisine dishes fresh every day, with good ingredients and a warm welcome.', ['name' => $name, 'cuisine' => mb_strtolower($cuisine)])
                : __(':name cooks fresh every day, with good ingredients and a warm welcome.', ['name' => $name])),
            'about_card_1' => __('Order online'),
            'about_card_2' => __('Fresh ingredients'),
            'about_card_3' => __('Book a table'),
            'featured_heading' => __('Our most-loved dishes'),
            default => '',
        };
    }

    public function setting(string $key, ?TenantSite $site = null): ?string
    {
        $value = (($site ?? $this->site())->settings ?? [])[$key] ?? null;

        return is_scalar($value) && (string) $value !== '' ? (string) $value : null;
    }

    /**
     * The restaurant-branded "not found" page; null leaves the default page.
     * Unknown addresses never reach tenancy middleware, so the host is resolved here.
     */
    public static function notFound(Request $request): ?Response
    {
        return self::errorPage($request, 404);
    }

    /** The restaurant-branded error page (404 or 500) in the active theme; null leaves the default page. */
    public static function errorPage(Request $request, int $status): ?Response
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
            return $tenant->run(function () use ($request, $status): Response {
                $website = app(self::class);
                $site = $website->site();
                app()->setLocale(is_string($l = $request->hasSession() ? $request->session()->get('site.locale') : null) ? $l : app()->getLocale());
                View::share(['site' => $site, 'theme' => $website->theme($site), 'website' => $website, 'catalog' => app(Catalog::class)]);

                return $status === 404
                    ? response()->view('website.pages.404', ['pageTitle' => __('Page not found')], 404)
                    : response()->view('website.pages.error', ['pageTitle' => __('Something went wrong')], $status);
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

        // The asset build is part of the key: a new deploy never serves pages pointing at old files.
        $build = (string) @filemtime(public_path('build/manifest.json'));

        return 'website:'.$site->tenant_id.':'.$site->content_version.':'.$build.':'.$theme->key.':'.app()->getLocale().':'.sha1($path);
    }
}
