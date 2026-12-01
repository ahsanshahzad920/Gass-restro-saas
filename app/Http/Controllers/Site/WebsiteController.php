<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Filament\Restaurant\RestaurantResource;
use App\Models\GalleryImage;
use App\Models\OnlineMenu;
use App\Models\SiteBlock;
use App\Models\SitePost;
use App\Models\SitePostCategory;
use App\Models\TenantPage;
use App\Support\Website\Seo;
use App\Support\Website\Website;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Public website pages, rendered by the active theme. Every query is tenant scoped. */
final class WebsiteController
{
    public function __construct(private readonly Website $website) {}

    public function home(Seo $seo): View
    {
        $site = $this->website->site();
        $theme = $this->website->theme($site);

        return view('website.home', ['sections' => $this->website->sections($theme, $site), 'jsonLd' => $seo->restaurant()]);
    }

    /** The full menu is the existing online order page (search, categories, cart, checkout). */
    public function menu(): RedirectResponse
    {
        $slug = OnlineMenu::query()->where('is_default', true)->where('is_active', true)->value('slug');

        $query = array_filter(request()->only(['cat', 'q', 'add']));

        return redirect($slug !== null ? route('tenant.online-menu', ['slug' => $slug, ...$query]) : route('tenant.order', $query));
    }

    public function about(): View
    {
        return $this->page('about', __('About us'));
    }

    public function contact(): View
    {
        return $this->page('contact', __('Contact'));
    }

    public function reservations(): View
    {
        abort_unless(RestaurantResource::moduleOn('reservations'), 404);

        return $this->page('reservations', __('Book a table'));
    }

    public function gallery(): View
    {
        return $this->page('gallery', __('Gallery'), ['images' => GalleryImage::query()->with('media')->where('is_visible', true)->orderBy('sort')->paginate(24)]);
    }

    public function faq(): View
    {
        return $this->page('faq', __('Frequently asked questions'), ['faqs' => SiteBlock::query()->shown('faq')->get()]);
    }

    public function team(): View
    {
        return $this->page('team', __('Our team'));
    }

    public function blog(Request $request): View
    {
        $category = $request->filled('category') ? SitePostCategory::query()->where('slug', (string) $request->query('category'))->firstOrFail() : null;

        return $this->page('blog', __('Blog'), [
            'posts' => SitePost::query()->published()->with(['media', 'category'])->when($category, fn ($query) => $query->where('site_post_category_id', $category?->id))->paginate(9)->withQueryString(),
            'categories' => SitePostCategory::query()->orderBy('sort')->get(),
            'category' => $category,
        ]);
    }

    public function post(string $slug): View
    {
        $post = SitePost::query()->published()->with(['media', 'category'])->where('slug', $slug)->firstOrFail();

        return $this->page('post', (string) (($post->seo['title'] ?? null) ?: $post->title), [
            'post' => $post,
            'pageDescription' => ($post->seo['description'] ?? null) ?: $post->excerpt,
            'ogImage' => $post->image(),
            'ogType' => 'article',
            'related' => SitePost::query()->published()->whereKeyNot($post->id)->with(['media', 'category'])->limit(3)->get(),
        ]);
    }

    public function customPage(string $slug): View
    {
        $page = TenantPage::query()->where('is_published', true)->where('slug', $slug)->firstOrFail();

        return $this->page('custom', (string) (($page->seo['title'] ?? null) ?: $page->title), [
            'page' => $page,
            'pageDescription' => $page->seo['description'] ?? null,
        ]);
    }

    /** @param array<string, mixed> $data */
    private function page(string $view, string $title, array $data = []): View
    {
        return view('website.pages.'.$view, ['pageTitle' => $title, ...$data]);
    }
}
