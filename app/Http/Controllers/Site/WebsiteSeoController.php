<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Filament\Restaurant\RestaurantResource;
use App\Models\MenuCategory;
use App\Models\SitePost;
use App\Models\TenantPage;
use App\Support\Money\MoneyFormat;
use App\Support\Website\Catalog;
use App\Support\Website\Hours;
use App\Support\Website\Website;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/** Per-restaurant sitemap.xml and robots.txt. A website that is off is not indexed. */
final class WebsiteSeoController
{
    public function sitemap(): Response
    {
        // Served whenever the Website module is on (an unpublished site is still kept out of search by robots.txt).
        abort_unless(RestaurantResource::moduleOn('website'), 404);

        $urls = [route('tenant.home'), route('tenant.site.menu'), route('tenant.site.about'), route('tenant.site.contact'), route('tenant.site.gallery'), route('tenant.site.faq'), route('tenant.site.team'), route('tenant.site.blog')];
        if (RestaurantResource::moduleOn('reservations')) {
            $urls[] = route('tenant.site.reservations');
        }
        $entries = array_map(fn (string $url): array => ['loc' => $url, 'lastmod' => null], $urls);

        // Menu categories: /menu/{category}.
        foreach (MenuCategory::query()->where('is_active', true)->whereNotNull('slug')->orderBy('sort')->get(['slug', 'updated_at']) as $category) {
            $entries[] = ['loc' => route('tenant.online-menu', $category->slug), 'lastmod' => $category->updated_at?->toAtomString()];
        }
        foreach (SitePost::query()->published()->get(['slug', 'updated_at']) as $post) {
            $entries[] = ['loc' => route('tenant.site.post', $post->slug), 'lastmod' => $post->updated_at?->toAtomString()];
        }
        foreach (TenantPage::query()->where('is_published', true)->get(['slug', 'updated_at']) as $page) {
            $entries[] = ['loc' => route('tenant.site.page', $page->slug), 'lastmod' => $page->updated_at?->toAtomString()];
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach ($entries as $entry) {
            $xml .= '<url><loc>'.e($entry['loc']).'</loc>'.($entry['lastmod'] ? '<lastmod>'.e($entry['lastmod']).'</lastmod>' : '').'</url>';
        }

        return response($xml.'</urlset>', 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    public function robots(Website $website): Response
    {
        // Unpublished site: nothing indexed until the owner publishes it. Private pages are never indexed.
        $body = $website->enabled()
            ? "User-agent: *\nDisallow: /account\nDisallow: /cart\nDisallow: /checkout\nDisallow: /login\nDisallow: /register\nDisallow: /item/\nDisallow: /site/\nDisallow: /t/\n"
            : "User-agent: *\nDisallow: /\n";
        if (RestaurantResource::moduleOn('website')) {
            $body .= 'Sitemap: '.route('tenant.site.sitemap')."\n";
        }

        return response($body, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    /** /llms.txt: a plain summary for AI assistants: who, where, when, pages and the menu with prices. */
    public function llms(Website $website, Catalog $catalog): Response
    {
        abort_unless(RestaurantResource::moduleOn('website'), 404);
        $site = $website->site();
        $branch = $catalog->branch();
        $format = MoneyFormat::for(tenant());
        $lines = ['# '.tenant()?->getAttribute('name'), ''];
        if (filled($site->tagline)) {
            $lines[] = '> '.$site->tagline;
            $lines[] = '';
        }
        $address = trim(implode(', ', array_filter([$branch?->address_line1, $branch?->city, $branch?->postal_code])));
        $lines[] = '- Website: '.route('tenant.home');
        $address !== '' && $lines[] = '- Address: '.$address;
        filled($branch?->phone) && $lines[] = '- Phone: '.$branch->phone;
        $state = Hours::state($branch);
        $state['label'] !== '' && $lines[] = '- Now: '.$state['label'];
        $lines[] = '';
        $lines[] = '## Pages';
        foreach (['Menu and online ordering' => 'tenant.site.menu', 'Book a table' => 'tenant.site.reservations', 'About' => 'tenant.site.about', 'Contact' => 'tenant.site.contact'] as $label => $route) {
            $lines[] = '- ['.$label.']('.route($route).')';
        }
        $lines[] = '';
        $lines[] = '## Menu';
        foreach ($catalog->categories() as $category) {
            $lines[] = '';
            $lines[] = '### '.$category->name;
            foreach ($catalog->inCategory($category->id, 50) as $item) {
                $lines[] = '- '.$item->name.': '.$format->format($item->price_minor).($item->description ? ' - '.Str::limit(strip_tags((string) $item->description), 140) : '');
            }
        }

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
