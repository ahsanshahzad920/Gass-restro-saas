<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\PublishStatus;
use App\Enums\TenantStatus;
use App\Models\Branch;
use App\Models\Faq;
use App\Models\LandingSection;
use App\Models\Page;
use App\Models\Plan;
use App\Models\PlanFeature;
use App\Models\Post;
use App\Models\Tenant;
use App\Models\TenantSite;
use App\Models\Testimonial;
use App\Support\Platform\LandingDefaults;
use App\Support\Settings\PlatformSettings;
use App\Support\Website\ThemeRegistry;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;

/**
 * The SaaS landing page, blog and plain pages on the central domain. Copy comes from Platform > Landing
 * page; plans, templates, restaurants, testimonials, FAQ and posts from their own tables. A section with
 * nothing to show is left out.
 */
final class LandingController extends Controller
{
    public function home(PlatformSettings $settings, ThemeRegistry $themes): View
    {
        $data = [
            'sections' => $this->homeSections(),
            'plans' => Plan::query()->where('is_active', true)->orderBy('sort')->with(['prices' => fn ($q) => $q->where('is_active', true)])->get(),
            'features' => PlanFeature::query()->where('is_public', true)->orderBy('sort')->get(),
            'restaurants' => $this->restaurants($themes),
            'testimonials' => Testimonial::query()->where('is_visible', true)->orderBy('sort')->limit(6)->get(),
            'faqs' => Faq::query()->where('is_visible', true)->orderBy('sort')->get(),
            'posts' => Post::query()->where('status', PublishStatus::Published)->where('published_at', '<=', now())->latest('published_at')->limit(3)->get(),
        ];

        return view('landing.home', $data + [
            'themes' => $themes->all(),
            'themeDemos' => $this->themeDemos(),
            'settings' => $settings,
            'pages' => $this->footerPages(),
        ]);
    }

    /**
     * The new Dine In marketing landing page (central domain only). All dynamic content is gathered into
     * one $landing array that the layout prints as window.LANDING for the page's own JavaScript.
     */
    public function index(ThemeRegistry $themes): View
    {
        $landing = [
            'signupUrl' => route('signup'),
            'loginUrl' => route('login'),
            'logos' => (array) config('landing.logos', []),
            'faqs' => array_map(fn ($f) => ['q' => $f[0], 'a' => $f[1]], (array) config('landing.faqs', [])),
            'plans' => $this->landingPlans(),
            'templates' => $this->landingTemplates($themes),
            'restaurants' => $this->landingRestaurants($themes),
        ];

        // Editable from Platform > Landing page (keys: flow, rush, explore). Empty => the page's own
        // JavaScript / Blade defaults are used, so the sections always render.
        $editable = LandingSection::query()->where('is_visible', true)
            ->whereIn('key', ['service', 'flow', 'rush', 'explore'])->get()->keyBy('key');
        $items = fn (?LandingSection $s): array => array_values((array) ($s?->content['items'] ?? []));
        $lines = fn (?string $t): array => array_values(array_filter(array_map('trim', explode("\n", (string) $t))));

        $landing['flow'] = array_map(fn (array $i): array => [
            'ic' => $i['icon'] ?? '', 't' => $i['title'] ?? '', 'sub' => $i['subtitle'] ?? '',
            'h' => $i['heading'] ?? '', 'd' => $i['text'] ?? '', 'c' => $lines($i['checks'] ?? ''),
        ], $items($editable->get('flow')));

        $landing['explore'] = array_map(fn (array $i): array => [
            'ic' => $i['icon'] ?? '', 'name' => $i['title'] ?? '', 'h' => $i['heading'] ?? '',
            'p' => $i['text'] ?? '', 'c' => $lines($i['checks'] ?? ''),
        ], $items($editable->get('explore')));

        if ($svc = $editable->get('service')) {
            $landing['service'] = [
                'link_url' => $svc->content['cta_url'] ?? '#features',
                'items' => array_map(fn (array $i): array => [
                    'ic' => $i['icon'] ?? '', 't' => $i['title'] ?? '', 'd' => $i['text'] ?? '',
                ], $items($svc)),
            ];
        }

        if ($rush = $editable->get('rush')) {
            $landing['rush'] = [
                'rows' => array_map(fn (array $i): array => [
                    'ic' => $i['icon'] ?? 'bell', 't' => $i['title'] ?? '', 'd' => $i['text'] ?? '',
                ], $items($rush)),
                'cta' => ['label' => $rush->content['cta_label'] ?? 'Explore the Dine In POS', 'url' => $rush->content['cta_url'] ?? '#pricing'],
            ];
        }

        return view('landing.index', ['landing' => $landing]);
    }

    /**
     * Active plans sorted by price for the pricing cards: name, description, monthly USD + AUD, a
     * human-readable feature list and the features the plan does not include, and the popular flag.
     * Falls back to config/landing.php when no active plan exists.
     *
     * @return list<array<string, mixed>>
     */
    private function landingPlans(): array
    {
        $labels = [
            'module.catalog' => 'Menu, modifiers and photos',
            'module.orders' => 'Online ordering, pickup and delivery',
            'module.website' => 'Restaurant website with themes',
            'module.reservations' => 'Table reservations',
            'module.pos' => 'Point of sale and kitchen display',
            'module.floors' => 'Floor plans and QR table ordering',
            'module.delivery' => 'Delivery app integrations',
            'module.reports' => 'Reports and best sellers',
            'module.inventory' => 'Stock and recipes',
            'module.growth' => 'Loyalty and gift cards',
            'module.assistant' => 'AI assistant',
        ];

        $plans = Plan::query()->where('is_active', true)->where('type', '!=', 'complimentary')
            ->orderBy('sort')->with(['prices' => fn ($q) => $q->where('is_active', true)->where('interval', 'monthly')])->get();

        if ($plans->isEmpty()) {
            return (array) config('landing.fallback_plans', []);
        }

        // The widest plan defines the full feature set; narrower plans show the rest greyed out.
        $allKeys = $plans->flatMap(fn (Plan $p) => array_keys(array_filter((array) $p->features)))->unique()->values();

        return $plans->map(function (Plan $plan) use ($labels, $allKeys): array {
            $own = array_keys(array_filter((array) $plan->features));
            $price = fn (string $cur): int => (int) round(($plan->prices->first(fn ($p) => $p->currency_code === $cur)?->amount_minor ?? 0) / 100);
            $label = fn (string $k): string => $labels[$k] ?? ucfirst(str_replace(['module.', '_'], ['', ' '], $k));

            return [
                'name' => (string) $plan->name,
                'description' => (string) ($plan->description ?: $plan->tagline ?: ''),
                'usd' => $price('USD'),
                'aud' => $price('AUD') ?: $price('USD'),
                'popular' => (bool) $plan->is_popular,
                'features' => array_values(array_map($label, $own)),
                'excluded' => $allKeys->reject(fn ($k) => in_array($k, $own, true))->map($label)->values()->all(),
            ];
        })->values()->all();
    }

    /**
     * One card per website theme for the templates carousel: slug (for the JS colour map), name,
     * description, a live demo URL and a preview image if the theme ships one.
     *
     * @return list<array<string, mixed>>
     */
    private function landingTemplates(ThemeRegistry $themes): array
    {
        $demos = $this->themeDemos();
        $cards = [];
        foreach ($themes->all() as $theme) {
            $cards[] = [
                'slug' => $theme->key,
                'name' => $theme->name,
                'description' => $theme->description,
                'url' => $demos[$theme->key] ?? null,
                'preview' => $theme->previewFile() !== null ? $theme->previewUrl() : null,
            ];
        }

        return $cards;
    }

    /**
     * Up to 6 restaurants flagged for the landing page: name, a brand colour, the theme name, the public
     * URL, a logo if one is uploaded, and whether it is a demo. Empty when none are flagged (the section
     * then hides itself).
     *
     * @return list<array<string, mixed>>
     */
    private function landingRestaurants(ThemeRegistry $themes): array
    {
        $cards = [];
        $tenants = Tenant::query()->where('show_on_landing', true)->where('status', TenantStatus::Active)
            ->orderBy('featured_sort')->limit(6)->get();

        foreach ($tenants as $tenant) {
            if (! $tenant instanceof Tenant) {
                continue;
            }
            $cards[] = $tenant->run(function () use ($tenant, $themes): array {
                $site = TenantSite::query()->first();
                $theme = $themes->find($site?->theme_key);

                return [
                    'name' => $tenant->name,
                    'color' => $theme->defaults['primary'] ?? '#0f8a52',
                    'theme' => $theme?->name,
                    'url' => $tenant->url(),
                    'logo' => $site?->getFirstMediaUrl('logo') ?: null,
                    'demo' => (bool) $tenant->is_demo,
                ];
            });
        }

        return $cards;
    }

    /**
     * A live demo restaurant for each website theme, so a template card can link to a full working site.
     * One demo per theme (the first published demo restaurant found), keyed by the theme's key.
     *
     * @return array<string, string> theme key => public URL of a demo restaurant on that theme
     */
    private function themeDemos(): array
    {
        $map = [];
        foreach (Tenant::query()->where('is_demo', true)->where('status', TenantStatus::Active)->get() as $tenant) {
            if (! $tenant instanceof Tenant) {
                continue;
            }
            $tenant->run(function () use ($tenant, &$map): void {
                $site = TenantSite::query()->first();
                $key = $site?->theme_key;
                if (is_string($key) && $key !== '' && ($site?->is_published ?? false) && ! isset($map[$key])) {
                    $map[$key] = $tenant->url();
                }
            });
        }

        return $map;
    }

    public function blog(PlatformSettings $settings): View
    {
        $posts = Post::query()->where('status', PublishStatus::Published)->where('published_at', '<=', now())->latest('published_at')->paginate(9);

        return view('landing.blog', ['posts' => $posts, 'settings' => $settings, 'pages' => $this->footerPages(), 'sections' => $this->sections()]);
    }

    public function post(string $slug, PlatformSettings $settings): View
    {
        $post = Post::query()->where('slug', $slug)->where('status', PublishStatus::Published)->where('published_at', '<=', now())->firstOrFail();

        return view('landing.post', ['post' => $post, 'settings' => $settings, 'pages' => $this->footerPages(), 'sections' => $this->sections()]);
    }

    /** Platform pages served at the top level (/privacy); /p/{slug} for these redirects there. */
    public const array TOP_LEVEL_PAGES = ['privacy', 'terms', 'refunds', 'about', 'contact'];

    /** The public link of a platform page. */
    public static function pageUrl(string $slug): string
    {
        return in_array($slug, self::TOP_LEVEL_PAGES, true) ? route('page', $slug) : route('page.other', $slug);
    }

    public function otherPage(string $slug, PlatformSettings $settings): View|RedirectResponse
    {
        return in_array($slug, self::TOP_LEVEL_PAGES, true) ? redirect()->route('page', $slug, 301) : $this->page($slug, $settings);
    }

    public function page(string $slug, PlatformSettings $settings): View
    {
        $page = Page::query()->where('slug', $slug)->where('status', PublishStatus::Published)->firstOrFail();

        return view('landing.page', ['page' => $page, 'settings' => $settings, 'pages' => $this->footerPages(), 'sections' => $this->sections()]);
    }

    /**
     * Restaurants that agreed to be shown (show_on_landing) and are live. Demo restaurants never appear,
     * except locally with LANDING_SHOW_DEMO=true, where they carry a "Demo" pill.
     *
     * @return list<array{name: string, url: string, city: string|null, theme: string|null, cover: string|null, logo: string|null, demo: bool}>
     */
    private function restaurants(ThemeRegistry $themes): array
    {
        $query = Tenant::query()->where('show_on_landing', true)->where('status', TenantStatus::Active);
        if (config('dinein.landing_show_demo') !== true || app()->isProduction()) {
            $query->where('is_demo', false);
        }

        $cards = [];
        foreach ($query->orderBy('featured_sort')->limit(8)->get() as $tenant) {
            if (! $tenant instanceof Tenant) {
                continue;
            }
            $cards[] = $tenant->run(function () use ($tenant, $themes): array {
                $site = TenantSite::query()->first();
                $cover = $site?->getFirstMediaUrl('hero') ?: $site?->media->first(fn ($m): bool => ! in_array($m->collection_name, ['logo', 'favicon'], true))?->getUrl();

                return [
                    'name' => $tenant->name,
                    'url' => $tenant->url(),
                    'city' => Branch::query()->where('is_default', true)->value('city'),
                    'theme' => $themes->find($site?->theme_key)?->name,
                    'cover' => $cover ?: null,
                    'logo' => $site?->getFirstMediaUrl('logo') ?: null,
                    'demo' => $tenant->is_demo,
                ];
            });
        }

        return $cards;
    }

    /** @return Collection<string, LandingSection> */
    private function sections(): Collection
    {
        return LandingSection::query()->where('is_visible', true)->whereIn('key', ['footer', 'cta'])->get()->keyBy('key');
    }

    /**
     * Visible sections by key. A section with no row yet (fresh or restored database) uses its default
     * copy; a section an admin switched off stays off.
     *
     * @return Collection<string, LandingSection>
     */
    private function homeSections(): Collection
    {
        $stored = LandingSection::query()->orderBy('sort')->get()->keyBy('key');
        $sort = 0;

        foreach (LandingDefaults::sections() as $key => $content) {
            $sort += 10;
            if (! $stored->has($key)) {
                $stored->put($key, new LandingSection(['key' => $key, 'content' => $content, 'is_visible' => true, 'sort' => $sort]));
            }
        }

        return $stored->filter(fn (LandingSection $s): bool => (bool) $s->is_visible)->sortBy('sort');
    }

    /** @return Collection<int, Page> */
    private function footerPages(): Collection
    {
        return Page::query()->where('status', PublishStatus::Published)->orderBy('id')->get(['id', 'slug', 'title']);
    }
}
