<?php

declare(strict_types=1);

namespace App\Support\Website;

use App\Filament\Restaurant\RestaurantResource;
use App\Models\MenuItem;
use App\Models\OpeningHour;
use App\Support\Money\Money;

/** schema.org Restaurant and Menu data for the home page. */
final readonly class Seo
{
    public function __construct(private Website $website, private Catalog $catalog) {}

    /** @return array<string, mixed> */
    public function restaurant(): array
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
            '@type' => 'Restaurant',
            'name' => $tenant?->name,
            'url' => route('tenant.home'),
            'description' => $site->tagline,
            'logo' => $site->getFirstMediaUrl('logo') ?: null,
            'telephone' => $this->website->setting('phone', $site) ?? $branch?->phone,
            'email' => $this->website->setting('email', $site) ?? $branch?->email,
            'address' => $branch?->address_line1 ? ['@type' => 'PostalAddress', 'streetAddress' => $branch->address_line1, 'addressLocality' => $branch->city] : null,
            'openingHoursSpecification' => $hours ?: null,
            'servesCuisine' => $this->catalog->categories()->take(5)->pluck('name')->all() ?: null,
            'acceptsReservations' => RestaurantResource::moduleOn('reservations') ? 'True' : 'False',
            'hasMenu' => [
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
}
