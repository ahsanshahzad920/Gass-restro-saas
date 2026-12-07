<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\PublishStatus;
use App\Enums\TenantStatus;
use App\Models\Page;
use App\Models\Plan;
use App\Models\Post;
use App\Models\Tenant;
use App\Models\TenantSite;
use Illuminate\Http\Response;

/** The platform's sitemap.xml, robots.txt and llms.txt on the central domain. */
final class PlatformSeoController
{
    public function sitemap(): Response
    {
        $entries = [['loc' => route('home'), 'lastmod' => null], ['loc' => route('blog'), 'lastmod' => null]];
        foreach (Page::query()->where('status', PublishStatus::Published)->get(['slug', 'updated_at']) as $page) {
            $entries[] = ['loc' => LandingController::pageUrl($page->slug), 'lastmod' => $page->updated_at?->toAtomString()];
        }
        foreach (Post::query()->where('status', PublishStatus::Published)->where('published_at', '<=', now())->get(['slug', 'updated_at']) as $post) {
            $entries[] = ['loc' => route('blog.post', $post->slug), 'lastmod' => $post->updated_at?->toAtomString()];
        }
        foreach ($this->liveSites() as $tenant) {
            $entries[] = ['loc' => $tenant->url(), 'lastmod' => null];
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach ($entries as $entry) {
            $xml .= '<url><loc>'.e($entry['loc']).'</loc>'.($entry['lastmod'] ? '<lastmod>'.e($entry['lastmod']).'</lastmod>' : '').'</url>';
        }

        return response($xml.'</urlset>', 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    public function robots(): Response
    {
        $private = ['/admin', '/manage', '/dashboard', '/account', '/login', '/register', '/signup', '/user', '/invitations', '/billing', '/styleguide'];

        return response("User-agent: *\n".implode('', array_map(fn (string $p): string => "Disallow: {$p}\n", $private)).'Sitemap: '.route('platform.sitemap')."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    /** A plain-text summary for AI assistants (llmstxt.org): what Dine In is, features, pricing and key links. */
    public function llms(): Response
    {
        $name = (string) config('app.name');
        $lines = ["# {$name}", '', '> Restaurant software: an online ordering website with themes, table QR ordering, POS and kitchen screen, reservations, loyalty and an AI ordering assistant, in one back office per restaurant.', ''];

        $lines[] = '## Plans';
        foreach (Plan::query()->where('is_active', true)->orderBy('sort')->with(['prices' => fn ($q) => $q->where('is_active', true)])->get() as $plan) {
            $prices = $plan->prices->map(fn ($p): string => number_format($p->amount_minor / 100, 2).' '.$p->currency_code.'/'.$p->interval->value)->implode(', ');
            $lines[] = '- '.$plan->name.($plan->tagline ? ': '.$plan->tagline : '').($prices !== '' ? " ({$prices})" : '');
        }

        $lines = [...$lines, '', '## Links', '- [Home]('.route('home').')', '- [Pricing]('.route('home').'#pricing)', '- [Features]('.route('home').'#features)', '- [Blog]('.route('blog').')'];
        foreach (Page::query()->where('status', PublishStatus::Published)->orderBy('id')->get(['slug', 'title']) as $page) {
            $lines[] = '- ['.$page->title.']('.LandingController::pageUrl($page->slug).')';
        }

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    /** @return list<Tenant> live, non-demo restaurants with a published website */
    private function liveSites(): array
    {
        $out = [];
        foreach (Tenant::query()->where('status', TenantStatus::Active)->where('is_demo', false)->get() as $tenant) {
            if ($tenant instanceof Tenant && $tenant->run(fn (): bool => (bool) TenantSite::query()->value('is_published'))) {
                $out[] = $tenant;
            }
        }

        return $out;
    }
}
