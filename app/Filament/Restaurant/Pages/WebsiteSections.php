<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Pages;

use App\Filament\Restaurant\Concerns\Translatable;
use App\Models\MenuItem;
use App\Support\Website\ThemeRegistry;
use App\Support\Website\Website;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Str;
use Livewire\WithFileUploads;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use UnitEnum;

/**
 * Website › Sections: turn home page sections on or off, drag them into order and give each its own
 * heading. Sections the active theme does not use are labelled and kept for other themes.
 */
class WebsiteSections extends Page
{
    use WithFileUploads;

    /** Images per section: collection => [label, size hint, how many]. Uploads become WebP, resized, with responsive sizes. */
    public const array IMAGES = [
        'hero' => [
            'hero' => ['Main image (background in Dessert, right-side photo in Spice & Heritage)', '1920×900 px, JPG or WebP', 1],
            'hero_floats' => ['Floating images (Dessert)', '600×600 px, transparent PNG or WebP', 4],
        ],
        'about' => ['about_image' => ['About photo', '900×1000 px, JPG or WebP', 1]],
    ];

    /** Icons offered for feature cards. */
    public const array ICONS = ['truck', 'sparkles', 'leaf', 'clock', 'heart', 'star', 'chef-hat', 'cake', 'ice-cream-cone', 'coffee', 'gift', 'badge-check'];

    /** @var array<string, mixed> */
    public array $uploads = [];

    /** @var list<int|string|null> */
    public array $spotlight = [null, null, null];

    /** @var list<int|string|null> */
    public array $special = [];

    public bool $specialAuto = true;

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
        $settings = (array) (app(Website::class)->site()->settings ?? []);
        $ids = fn (string $key): array => array_values(array_filter(array_map('intval', explode(',', (string) ($settings[$key] ?? '')))));
        $this->spotlight = array_pad(array_slice($ids('spotlight_items'), 0, 3), 3, null);
        $this->special = $ids('special_items');
        $this->specialAuto = $this->special === [];
    }

    /** @return array<int, string> Active menu items for the pickers. */
    public function itemOptions(): array
    {
        return MenuItem::query()->where('is_active', true)->orderBy('name->'.app()->getLocale())->get(['id', 'name'])
            ->mapWithKeys(fn ($i) => [$i->id => (string) $i->name])->all();
    }

    /**
     * What each text field means for a section (top bar: announcement + coupon line).
     *
     * @return array<string, string>
     */
    public function fieldLabels(string $key): array
    {
        return match ($key) {
            'top_bar' => ['text' => __('Announcement (e.g. delivery info)'), 'subheading' => __('Coupon message (Dessert)')],
            default => ['heading' => __('Heading'), 'subheading' => __('Small text above / below'), 'text' => __('Text'), 'button' => __('Button label'), 'button2' => __('Second button label')],
        };
    }

    /** @return list<array{id: int, url: string, collection: string}> */
    public function media(string $collection): array
    {
        return app(Website::class)->site()->getMedia($collection)->map(fn (Media $m) => ['id' => $m->id, 'url' => $m->getUrl($m->hasGeneratedConversion('card') ? 'card' : ($m->hasGeneratedConversion('web') ? 'web' : '')), 'collection' => $collection])->all();
    }

    public function upload(string $section, string $collection): void
    {
        abort_unless(static::canAccess() && isset(self::IMAGES[$section][$collection]), 403);
        $this->validate(["uploads.{$collection}" => ['required'], "uploads.{$collection}.*" => ['image', 'mimes:jpg,jpeg,png,webp', 'max:8192']], [], ["uploads.{$collection}.*" => __('image')]);
        $site = app(Website::class)->site();
        $max = self::IMAGES[$section][$collection][2];
        foreach (array_slice((array) $this->uploads[$collection], 0, $max) as $file) {
            $site->addMedia($file->getRealPath())->usingFileName(Str::random(12).'.'.$file->getClientOriginalExtension())->toMediaCollection($collection);
        }
        // Keep the newest ones when there are more than the section uses.
        $site->getMedia($collection)->sortByDesc('id')->slice($max)->each->delete();
        $site->touch();
        Website::bump();
        unset($this->uploads[$collection]);
        Notification::make()->success()->title(__('Image saved'))->send();
    }

    public function removeImage(int $id): void
    {
        abort_unless(static::canAccess(), 403);
        $site = app(Website::class)->site();
        $site->media()->whereKey($id)->first()?->delete();
        Website::bump();
    }

    public function addFeature(int $index): void
    {
        if (count($this->rows[$index]['features'] ?? []) < 3) {
            $this->rows[$index]['features'][] = ['icon' => 'sparkles', 'title' => [], 'text' => []];
        }
    }

    public function removeFeature(int $index, int $feature): void
    {
        unset($this->rows[$index]['features'][$feature]);
        $this->rows[$index]['features'] = array_values($this->rows[$index]['features']);
    }

    public function savePicks(): void
    {
        abort_unless(static::canAccess(), 403);
        $valid = array_keys($this->itemOptions());
        $clean = fn (array $ids): string => implode(',', array_unique(array_filter(array_map('intval', $ids), fn (int $id) => in_array($id, $valid, true))));
        $site = app(Website::class)->site();
        $site->update(['settings' => [...(array) ($site->settings ?? []), 'spotlight_items' => $clean($this->spotlight), 'special_items' => $this->specialAuto ? '' : $clean($this->special)]]);
        Notification::make()->success()->title(__('Saved'))->send();
    }

    /** @return array<string, string> */
    public function labels(): array
    {
        return [
            'top_bar' => __('Top bar'), 'header' => __('Header'), 'hero' => __('Hero'), 'categories' => __('Categories'), 'about' => __('About'),
            'featured_slider' => __('Special items slider'), 'promo_banners' => __('Promo banners'), 'product_slider' => __('Product slider'),
            'product_tabs' => __('Product tabs'), 'spotlight' => __('Spotlight (3 items)'), 'price_list' => __('Price list'), 'special_offers' => __('Special offers'), 'team' => __('Team'),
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
        $limit = fn (mixed $texts, int $n): array => array_filter(array_map(fn ($v) => mb_substr(trim((string) $v), 0, $n), (array) $texts));
        $url = fn (mixed $v): string => preg_match('#^(https?://|/|\#|mailto:|tel:)#i', $v = trim((string) $v)) === 1 ? mb_substr($v, 0, 300) : '';
        $rows = array_values(array_filter(array_map(fn (array $row): ?array => in_array($row['key'] ?? null, Website::SECTIONS, true) ? Website::row($row['key'], [
            'visible' => $this->locked($row['key']) || (bool) ($row['visible'] ?? true),
            'heading' => $limit($row['heading'] ?? [], 120), 'subheading' => $limit($row['subheading'] ?? [], 200),
            'text' => $limit($row['text'] ?? [], 600), 'button' => $limit($row['button'] ?? [], 40), 'button2' => $limit($row['button2'] ?? [], 40),
            'link' => $url($row['link'] ?? ''), 'link2' => $url($row['link2'] ?? ''),
            'features' => array_map(fn ($f) => ['icon' => in_array($f['icon'] ?? '', self::ICONS, true) ? $f['icon'] : 'sparkles', 'title' => $limit($f['title'] ?? [], 60), 'text' => $limit($f['text'] ?? [], 160)], (array) ($row['features'] ?? [])),
        ]) : null, $this->rows)));

        $site = app(Website::class)->site();
        $site->update(['sections' => $rows]);
        $this->rows = app(Website::class)->sectionRows($site);
        activity('website')->causedBy(auth()->user())->performedOn($site)->event('website.sections')->withProperties(['order' => array_column($rows, 'key')])->log('Website sections changed');

        if ($notify) {
            Notification::make()->success()->title(__('Saved'))->send();
        }
    }
}
