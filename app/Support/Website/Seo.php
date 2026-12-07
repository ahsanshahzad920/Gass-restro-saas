<?php

declare(strict_types=1);

namespace App\Support\Website;

use App\Filament\Restaurant\RestaurantResource;
use App\Models\MenuItem;
use App\Models\OpeningHour;
use App\Support\Money\Money;
use App\Support\Money\MoneyFormat;
use App\Support\Seo\OgImage;

/** schema.org Restaurant and Menu data for the home page. */
final readonly class Seo
{
    public function __construct(private Website $website, private Catalog $catalog) {}

    /**
     * Restaurant / LocalBusiness JSON-LD; with the full Menu on the home and menu pages, a link to it elsewhere.
     *
     * @return array<string, mixed>
     */
    public function restaurant(bool $withMenu = true): array
    {
        $tenant = tenant();
        $site = $this->website->site();
        $branch = $this->catalog->branch();
        $days = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];
        $hours = $branch === null ? [] : OpeningHour::query()->where('branch_id', $branch->id)->get()->map(fn (OpeningHour $h): array => [
            '@type' => 'OpeningHoursSpecification', 'dayOfWeek' => $days[$h->weekday] ?? 'Monday', 'opens' => substr($h->opens_at, 0, 5), 'closes' => substr($h->closes_at, 0, 5),
        ])->all();
        $currency = $tenant?->currency_code;

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => ['Restaurant', 'LocalBusiness'],
            'name' => $tenant?->name,
            'url' => route('tenant.home'),
            'description' => $site->tagline,
            'logo' => $site->getFirstMediaUrl('logo') ?: null,
            'telephone' => $this->website->setting('phone', $site) ?? $branch?->phone,
            'email' => $this->website->setting('email', $site) ?? $branch?->email,
            'address' => $branch?->address_line1 || $branch?->city ? array_filter(['@type' => 'PostalAddress', 'streetAddress' => trim($branch->address_line1.' '.$branch->address_line2) ?: null,
                'addressLocality' => $branch->city, 'addressRegion' => $branch->region, 'postalCode' => $branch->postal_code, 'addressCountry' => $branch->country_code ?: $tenant?->getAttribute('country_code')]) : null,
            'priceRange' => $this->priceRange(),
            'openingHoursSpecification' => $hours ?: null,
            'servesCuisine' => $this->catalog->categories()->take(5)->pluck('name')->all() ?: null,
            'acceptsReservations' => RestaurantResource::moduleOn('reservations') ? 'True' : 'False',
            'image' => $this->image(),
            'geo' => $branch?->latitude !== null && $branch->longitude !== null ? ['@type' => 'GeoCoordinates', 'latitude' => (float) $branch->latitude, 'longitude' => (float) $branch->longitude] : null,
            'hasMenu' => ! $withMenu ? route('tenant.site.menu') : [
                '@type' => 'Menu',
                'url' => route('tenant.site.menu'),
                'hasMenuSection' => $this->catalog->categories()->take(10)->map(fn ($category): array => [
                    '@type' => 'MenuSection',
                    'name' => $category->name,
                    'hasMenuItem' => $this->catalog->inCategory($category->id, 20)->map(fn (MenuItem $item): array => array_filter([
                        '@type' => 'MenuItem',
                        'name' => $item->name,
                        'description' => $item->description,
                        'offers' => ['@type' => 'Offer', 'price' => number_format($item->price_minor / (10 ** Money::exponent((string) $currency)), Money::exponent((string) $currency), '.', ''), 'priceCurrency' => $currency],
                    ]))->all(),
                ])->all(),
            ],
        ]);
    }

    /**
     * The picture for link previews and JSON-LD: home hero, menu-page banner, logo, a dish photo,
     * else a generated 1200×630 card with the name on the brand colour. Never empty.
     */
    public function image(): string
    {
        $site = $this->website->site();
        $own = ($site->getFirstMediaUrl('hero') ?: $site->getFirstMediaUrl('menu_hero') ?: $site->getFirstMediaUrl('logo'))
            ?: $this->catalog->items()->first(fn (MenuItem $i) => $i->photoUrl() !== null)?->photoUrl();
        if ($own !== null && $own !== '') {
            return $own;
        }
        $theme = $this->website->theme($site);
        $line = $this->website->setting('cuisine', $site) ? __(':cuisine · Order online and book a table', ['cuisine' => $this->website->setting('cuisine', $site)]) : __('Order online and book a table');

        return OgImage::url((string) tenant()?->getAttribute('name'), $site->tagline ?: $line, (string) ($this->website->branding($theme, $site)['primary'] ?? '#1f2937'));
    }

    /** "$12–$38" from the menu's cheapest and dearest dish (null without a menu). */
    public function priceRange(): ?string
    {
        $prices = $this->catalog->items()->pluck('price_minor')->filter(fn ($p) => $p > 0);
        if ($prices->isEmpty()) {
            return null;
        }
        $format = MoneyFormat::for(tenant());

        return $format->format((int) $prices->min()).'–'.$format->format((int) $prices->max());
    }
}
