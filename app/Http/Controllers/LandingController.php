<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\PublishStatus;
use App\Enums\TenantStatus;
use App\Models\Faq;
use App\Models\LandingSection;
use App\Models\Page;
use App\Models\Plan;
use App\Models\PlanFeature;
use App\Models\Post;
use App\Models\Tenant;
use App\Models\Testimonial;
use App\Support\Settings\PlatformSettings;
use App\Support\Website\ThemeRegistry;
use Illuminate\Contracts\View\View;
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
            'sections' => LandingSection::query()->where('is_visible', true)->orderBy('sort')->get()->keyBy('key'),
            'plans' => Plan::query()->where('is_active', true)->orderBy('sort')->with(['prices' => fn ($q) => $q->where('is_active', true)])->get(),
            'features' => PlanFeature::query()->where('is_public', true)->orderBy('sort')->get(),
            'restaurants' => Tenant::query()->where('is_featured', true)->where('status', TenantStatus::Active)->orderBy('featured_sort')->limit(8)->get(),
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

    public function page(string $slug, PlatformSettings $settings): View
    {
        $page = Page::query()->where('slug', $slug)->where('status', PublishStatus::Published)->firstOrFail();

        return view('landing.page', ['page' => $page, 'settings' => $settings, 'pages' => $this->footerPages(), 'sections' => $this->sections()]);
    }

    /** @return Collection<string, LandingSection> */
    private function sections(): Collection
    {
        return LandingSection::query()->where('is_visible', true)->whereIn('key', ['footer', 'cta'])->get()->keyBy('key');
    }

    /** @return Collection<int, Page> */
    private function footerPages(): Collection
    {
        return Page::query()->where('status', PublishStatus::Published)->orderBy('id')->get(['id', 'slug', 'title']);
    }
}
