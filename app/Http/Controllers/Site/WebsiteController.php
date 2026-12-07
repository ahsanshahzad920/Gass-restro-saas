<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Filament\Restaurant\RestaurantResource;
use App\Models\Branch;
use App\Models\GalleryImage;
use App\Models\SiteBlock;
use App\Models\SitePost;
use App\Models\SitePostCategory;
use App\Models\TenantPage;
use App\Support\Website\Seo;
use App\Support\Website\Website;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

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

    public function about(): View
    {
        return $this->page('about', __('About us'), ['pageDescription' => $this->describe('about')]);
    }

    public function contact(): View
    {
        return $this->page('contact', __('Contact'), ['pageDescription' => $this->describe('contact')]);
    }

    public function reservations(): View
    {
        abort_unless(RestaurantResource::moduleOn('reservations'), 404);

        return $this->page('reservations', __('Book a table'), ['pageDescription' => $this->describe('reservations')]);
    }

    public function gallery(): View
    {
        return $this->page('gallery', __('Gallery'), ['pageDescription' => $this->describe('gallery'), 'images' => GalleryImage::query()->with('media')->where('is_visible', true)->orderBy('sort')->paginate(24)]);
    }

    public function faq(): View
    {
        return $this->page('faq', __('Frequently asked questions'), ['pageDescription' => $this->describe('faq'), 'faqs' => SiteBlock::query()->shown('faq')->get()]);
    }

    public function team(): View
    {
        return $this->page('team', __('Our team'), ['pageDescription' => $this->describe('team')]);
    }

    public function blog(Request $request): View
    {
        $category = $request->filled('category') ? SitePostCategory::query()->where('slug', (string) $request->query('category'))->firstOrFail() : null;

        return $this->page('blog', __('Blog'), [
            'pageDescription' => $this->describe('blog'),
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

    /** Each page its own meta description, from the restaurant's own details. */
    private function describe(string $page): string
    {
        $name = (string) tenant()?->getAttribute('name');
        $branch = Branch::query()->where('is_default', true)->first();
        $where = trim(implode(', ', array_filter([$branch?->address_line1, $branch?->city])));
        $site = $this->website->site();
        $about = trim(strip_tags((string) $site->about));

        return (string) match ($page) {
            'about' => $about !== '' ? Str::limit($about, 155) : __('The story of :name: who we are, what we cook and why our guests come back.', ['name' => $name]),
            'contact' => $where !== '' ? __('Contact :name at :where: phone, email, opening hours and directions.', ['name' => $name, 'where' => $where]) : __('Contact :name: phone, email, opening hours and directions.', ['name' => $name]),
            'reservations' => __('Book a table at :name online in a minute. Choose a time and we will confirm your booking.', ['name' => $name]),
            'gallery' => __('Photos of :name: our dishes, our dining room and our team.', ['name' => $name]),
            'faq' => __('Answers to common questions about :name: ordering, bookings, allergies and opening hours.', ['name' => $name]),
            'team' => __('Meet the people behind :name.', ['name' => $name]),
            'blog' => __('News, recipes and stories from the kitchen at :name.', ['name' => $name]),
            default => '',
        };
    }

    /** @param  array<string, mixed>  $data */
    private function page(string $view, string $title, array $data = []): View
    {
        return view('website.pages.'.$view, ['pageTitle' => $title, ...$data]);
    }
}
