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
            'settings' => $settings,
            'pages' => $this->footerPages(),
        ]);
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
