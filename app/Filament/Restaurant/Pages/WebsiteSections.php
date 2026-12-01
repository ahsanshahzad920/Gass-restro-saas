<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Pages;

use App\Filament\Restaurant\Concerns\Translatable;
use App\Support\Website\ThemeRegistry;
use App\Support\Website\Website;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use UnitEnum;

/**
 * Website › Sections: turn home page sections on or off, drag them into order and give each its own
 * heading. Sections the active theme does not use are labelled and kept for other themes.
 */
class WebsiteSections extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'lucide-layout-list';

    protected static string|UnitEnum|null $navigationGroup = 'Website';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'website/sections';

    protected string $view = 'filament.restaurant.website-sections';

    /** @var list<array<string, mixed>> */
    public array $rows = [];

    public ?string $editing = null;

    public static function getNavigationLabel(): string
    {
        return __('Sections');
    }

    public function getTitle(): string
    {
        return __('Website sections');
    }

    public static function canAccess(): bool
    {
        return WebsiteAppearance::canAccess();
    }

    public function mount(): void
    {
        $this->rows = app(Website::class)->sectionRows();
    }

    /** @return array<string, string> */
    public function labels(): array
    {
        return [
            'top_bar' => __('Top bar'), 'header' => __('Header'), 'hero' => __('Hero'), 'categories' => __('Categories'), 'about' => __('About'),
            'featured_slider' => __('Featured slider'), 'promo_banners' => __('Promo banners'), 'product_slider' => __('Product slider'),
            'product_tabs' => __('Product tabs'), 'price_list' => __('Price list'), 'special_offers' => __('Special offers'), 'team' => __('Team'),
            'testimonials' => __('Testimonials'), 'blog' => __('Blog'), 'reservation_map' => __('Reservation & map'), 'newsletter' => __('Newsletter'), 'footer' => __('Footer'),
        ];
    }

    /**
     * Where each section's content is edited.
     *
     * @return array<string, string>
     */
    public function contentLinks(): array
    {
        $panel = fn (string $page): string => url('manage/'.tenant()?->slug.'/'.$page);

        return [
            'hero' => $panel('website/hero-slides'), 'promo_banners' => $panel('website/promo-banners'), 'testimonials' => $panel('website/testimonials'),
            'team' => $panel('website/team'), 'blog' => $panel('website/posts'), 'about' => $panel('website/settings'), 'top_bar' => $panel('website/settings'),
            'footer' => $panel('website/settings'), 'reservation_map' => $panel('reservation-settings'),
            'categories' => $panel('categories'), 'featured_slider' => $panel('menu-items'), 'product_slider' => $panel('menu-items'), 'product_tabs' => $panel('categories'),
            'price_list' => $panel('menu-items'), 'special_offers' => $panel('menu-items'), 'newsletter' => $panel('website/subscribers'),
        ];
    }

    public function supported(string $key): bool
    {
        return app(ThemeRegistry::class)->get(app(Website::class)->site()->theme_key)->supports($key);
    }

    /** @return list<string> */
    public function languages(): array
    {
        return Translatable::languages();
    }

    public function locked(string $key): bool
    {
        return in_array($key, ['header', 'footer'], true);
    }

    /** @param list<string> $order */
    public function reorder(array $order): void
    {
        $byKey = collect($this->rows)->keyBy('key');
        $this->rows = collect($order)->filter(fn ($key) => $byKey->has($key))->map(fn ($key) => $byKey[$key])
            ->merge($byKey->except($order)->values())->values()->all();
        $this->save(false);
    }

    public function move(int $index, int $by): void
    {
        $to = $index + $by;
        if (! isset($this->rows[$index], $this->rows[$to])) {
            return;
        }
        [$this->rows[$index], $this->rows[$to]] = [$this->rows[$to], $this->rows[$index]];
        $this->save(false);
    }

    public function save(bool $notify = true): void
    {
        abort_unless(static::canAccess(), 403);
        $rows = array_values(array_filter(array_map(fn (array $row): ?array => in_array($row['key'] ?? null, Website::SECTIONS, true) ? [
            'key' => $row['key'],
            'visible' => $this->locked($row['key']) || (bool) ($row['visible'] ?? true),
            'heading' => array_filter(array_map(fn ($v) => mb_substr(trim((string) $v), 0, 120), (array) ($row['heading'] ?? []))),
            'subheading' => array_filter(array_map(fn ($v) => mb_substr(trim((string) $v), 0, 200), (array) ($row['subheading'] ?? []))),
        ] : null, $this->rows)));

        $site = app(Website::class)->site();
        $site->update(['sections' => $rows]);
        $this->rows = app(Website::class)->sectionRows($site);
        activity('website')->causedBy(auth()->user())->performedOn($site)->event('website.sections')->withProperties(['order' => array_column($rows, 'key')])->log('Website sections changed');

        if ($notify) {
            Notification::make()->success()->title(__('Saved'))->send();
        }
    }
}
