<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Pages;

use App\Filament\Restaurant\Concerns\Translatable;
use App\Models\MenuItem;
use App\Support\Website\SectionItems;
use App\Support\Website\ThemeRegistry;
use App\Support\Website\Website;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;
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
            'hero' => ['Main image (background in Dessert and Sports Bar, right-side photo in Spice & Heritage)', '1920×900 px, JPG or WebP', 1],
            'hero_floats' => ['Floating images (Dessert)', '600×600 px, transparent PNG or WebP', 4],
            'hero_poster' => ['Video poster frame (Sports Bar)', '1920×1080 px, JPG or WebP — shown on phones and while the video loads', 1],
        ],
        'about' => ['about_image' => ['About photo', '900×1000 px, JPG or WebP', 1]],
        'game_day' => ['game_image' => ['Photo of the TVs (Sports Bar)', '1280×960 px, JPG or WebP', 1]],
        'catering' => [
            'party_image' => ['Parties card photo (Sports Bar)', '1280×860 px, JPG or WebP', 1],
            'catering_image' => ['Catering card photo (Sports Bar)', '1280×860 px, JPG or WebP', 1],
        ],
    ];

    /** The hero background video (Sports Bar). Kept apart from IMAGES: different rules, bigger file. */
    public const string VIDEO_COLLECTION = 'hero_video';

    public const int VIDEO_MAX_KB = 20480;

    /**
     * Sections whose content is a repeatable list, and the fields each one asks for:
     * [legend, help text, fields].
     *
     * @var array<string, array{0: string, 1: string, 2: list<string>}>
     */
    public const array LISTS = [
        'events' => ['Weekly events', 'One row per night, for example “DJ every night” on Tue–Sat. The row for today is highlighted on the site.', ['title', 'text', 'days', 'time', 'icon', 'link']],
        'specials' => ['Specials & happy hour', 'Give each special its days and its time window. While the window is open, the site shows an “On now” badge — in your restaurant’s own time zone. Leave both times empty for all day.', ['title', 'text', 'days', 'time', 'price', 'item', 'link']],
        'drinks' => ['Drinks & beers on tap', 'Name, and optionally the style or ABV and the price. Leave the list empty and the section shows your text instead, for example “Ask your bartender for today’s taps”.', ['title', 'meta', 'price']],
        'game_day' => ['Upcoming big games', 'Date, the teams or the event, and optionally which screen. Past dates stop showing by themselves.', ['title', 'date', 'meta']],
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
            'top_bar' => ['text' => __('Promo line (e.g. delivery info)'), 'subheading' => __('Coupon message (Dessert)')],
            'drinks' => ['heading' => __('Heading'), 'subheading' => __('Small text above'), 'text' => __('Text shown when the list below is empty')],
            'game_day' => ['heading' => __('Heading'), 'subheading' => __('Small text above'), 'text' => __('Text about the screens'), 'button' => __('Heading above the games list')],
            'catering' => ['heading' => __('Section heading'), 'button' => __('Parties card title'), 'text' => __('Parties card text'), 'button2' => __('Catering card title'), 'subheading' => __('Catering card text')],
            'events', 'specials' => ['heading' => __('Heading'), 'subheading' => __('Small text above')],
            default => ['heading' => __('Heading'), 'subheading' => __('Small text above / below'), 'text' => __('Text'), 'button' => __('Button label'), 'button2' => __('Second button label')],
        };
    }

    /** @return list<array{id: int, url: string, collection: string}> */
    public function media(string $collection): array
    {
        return app(Website::class)->site()->getMedia($collection)->map(fn (Media $m) => ['id' => $m->id, 'url' => $m->getUrl($m->hasGeneratedConversion('card') ? 'card' : ($m->hasGeneratedConversion('web') ? 'web' : '')), 'collection' => $collection])->all();
    }

    /** The picture formats a slot takes, by what the file really is, and the extension each is saved as. */
    public const array IMAGE_TYPES = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];

    public const int IMAGE_MAX_KB = 8192;

    /**
     * Save the pictures chosen for one slot.
     *
     * What a slot hands back depends on how many pictures it takes: a one-picture slot has no
     * `multiple` on its input, so Livewire gives a single file, not a list. Both are wrapped into a
     * list here — casting the file object itself to an array would give its properties, and the
     * first of those is a string, which is what used to break every one-picture slot.
     *
     * A file is judged by its content, not by its name or by what the browser called it: Livewire
     * hands over a temporary `.bin` file, and a .jfif is a JPEG that most browsers send as
     * application/octet-stream. Nothing is saved unless every chosen file passes.
     */
    public function upload(string $section, string $collection): void
    {
        abort_unless(static::canAccess() && isset(self::IMAGES[$section][$collection]), 403);
        $field = "uploads.{$collection}";
        $this->resetErrorBag($field);

        $max = self::IMAGES[$section][$collection][2];
        $files = array_values(array_filter(
            Arr::wrap($this->uploads[$collection] ?? []),
            fn (mixed $file): bool => $file instanceof TemporaryUploadedFile,
        ));

        if ($files === []) {
            $this->fail($field, __('Choose a picture first.'));

            return;
        }

        // Every file is checked before any of them is saved, so a bad one cannot leave half a slot.
        $checked = [];
        foreach (array_slice($files, 0, $max) as $file) {
            // getimagesize reads the file's own header, so a .bin or a .jfif is judged on content.
            $size = @getimagesize($file->getRealPath());
            $extension = is_array($size) ? (self::IMAGE_TYPES[$size[2]] ?? null) : null;
            if ($extension === null) {
                $this->fail($field, __('":name" is not a JPG, PNG or WebP picture.', ['name' => $file->getClientOriginalName()]));

                return;
            }
            if ($file->getSize() > self::IMAGE_MAX_KB * 1024) {
                $this->fail($field, __('":name" is larger than :n MB.', ['name' => $file->getClientOriginalName(), 'n' => (int) (self::IMAGE_MAX_KB / 1024)]));

                return;
            }
            $checked[] = [$file, $extension];
        }

        $site = app(Website::class)->site();
        try {
            foreach ($checked as [$file, $extension]) {
                // Copied under its real extension first: the media library reads the file from disk
                // to decide what it is, and a `.bin` is not a picture to it.
                $path = tempnam(sys_get_temp_dir(), 'ws').'.'.$extension;
                copy($file->getRealPath(), $path);
                $site->addMedia($path)->usingFileName(Str::random(12).'.'.$extension)->toMediaCollection($collection);
            }
        } catch (Throwable $e) {
            report($e);
            $this->fail($field, __('The picture could not be saved. Please try again.'));

            return;
        }

        // Keep the newest ones when there are more than the section uses.
        $site->getMedia($collection)->sortByDesc('id')->slice($max)->each->delete();
        $site->touch();
        Website::bump();
        unset($this->uploads[$collection]);
        $site->refresh();
        Notification::make()->success()->title(__('Image saved'))->send();
    }

    /** Say why nothing was saved, both beside the slot and as a notification. */
    private function fail(string $field, string $message): void
    {
        $this->addError($field, $message);
        Notification::make()->danger()->title(__('Nothing was uploaded'))->body($message)->send();
    }

    /**
     * The hero background video. It is never served to a phone (the theme only gives the <video> a
     * source on a wide screen, with motion allowed and no data-saver hint), so the limit here is
     * about the owner's upload, not the visitor's data.
     */
    public function uploadVideo(): void
    {
        abort_unless(static::canAccess(), 403);
        $field = 'uploads.'.self::VIDEO_COLLECTION;
        $this->resetErrorBag($field);

        // Livewire hands over a `.bin`, so the type is read from the file itself, not from its name.
        $file = Arr::first(Arr::wrap($this->uploads[self::VIDEO_COLLECTION] ?? []), fn (mixed $f): bool => $f instanceof TemporaryUploadedFile);
        if (! $file instanceof TemporaryUploadedFile) {
            $this->fail($field, __('Choose a video first.'));

            return;
        }

        $extension = ['video/mp4' => 'mp4', 'video/webm' => 'webm'][(string) $file->getMimeType()] ?? null;
        if ($extension === null) {
            $this->fail($field, __('":name" is not an MP4 or WebM video.', ['name' => $file->getClientOriginalName()]));

            return;
        }
        if ($file->getSize() > self::VIDEO_MAX_KB * 1024) {
            $this->fail($field, __('":name" is larger than :n MB.', ['name' => $file->getClientOriginalName(), 'n' => (int) (self::VIDEO_MAX_KB / 1024)]));

            return;
        }

        $site = app(Website::class)->site();
        try {
            $path = tempnam(sys_get_temp_dir(), 'ws').'.'.$extension;
            copy($file->getRealPath(), $path);
            $site->addMedia($path)->usingFileName(Str::random(12).'.'.$extension)->toMediaCollection(self::VIDEO_COLLECTION);
        } catch (Throwable $e) {
            report($e);
            $this->fail($field, __('The video could not be saved. Please try again.'));

            return;
        }

        $site->touch();
        Website::bump();
        unset($this->uploads[self::VIDEO_COLLECTION]);
        $site->refresh();
        Notification::make()->success()->title(__('Video saved'))->send();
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

    /** A new, empty row at the end of a section's list. */
    public function addItem(int $index): void
    {
        abort_unless(isset($this->rows[$index], self::LISTS[$this->rows[$index]['key']]), 403);

        if (count($this->rows[$index]['items'] ?? []) < SectionItems::MAX) {
            $this->rows[$index]['items'][] = ['title' => [], 'text' => [], 'days' => [], 'start' => '', 'end' => '', 'date' => '', 'meta' => '', 'price' => '', 'icon' => '', 'item_id' => null, 'link' => ''];
        }
    }

    public function removeItem(int $index, int $item): void
    {
        abort_unless(isset($this->rows[$index]), 403);
        unset($this->rows[$index]['items'][$item]);
        $this->rows[$index]['items'] = array_values($this->rows[$index]['items']);
        $this->save(false);
    }

    /** @return array<int, string> The ISO weekday checkboxes of a list row. */
    public function weekdays(): array
    {
        return [1 => __('Mon'), 2 => __('Tue'), 3 => __('Wed'), 4 => __('Thu'), 5 => __('Fri'), 6 => __('Sat'), 7 => __('Sun')];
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
            'build_your_own' => __('Build your own / sauce picker'), 'catering' => __('Parties & catering'), 'location_hours' => __('Visit us'),
            'events' => __('Weekly events'), 'specials' => __('Specials & happy hour'), 'drinks' => __('Drinks on tap'), 'game_day' => __('Watch the game'), 'gallery' => __('Photo gallery'),
        ];
    }

    /**
     * Sections whose content is a list kept elsewhere: [url, link label].
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public function contentLinks(): array
    {
        $panel = fn (string $page): string => url('manage/'.tenant()?->slug.'/'.$page);

        return [
            'hero' => [$panel('website/hero-slides'), __('Manage slides →')],
            'promo_banners' => [$panel('website/promo-banners'), __('Manage banners →')],
            'testimonials' => [$panel('website/testimonials'), __('Manage testimonials →')],
            'blog' => [$panel('website/posts'), __('Manage posts →')],
            'team' => [$panel('website/team'), __('Manage team →')],
            'categories' => [$panel('categories'), __('Manage categories →')],
            'gallery' => [$panel('website/gallery'), __('Manage photos →')],
            'reviews' => [$panel('website/testimonials'), __('Manage reviews →')],
        ];
    }

    /**
     * What the live site shows when a field is left empty: the active theme's own wording.
     *
     * @return array<string, string>
     */
    public function defaults(string $key): array
    {
        $website = app(Website::class);
        $site = $website->site();
        $dessert = $site->theme_key === 'dessert';
        $map = [
            'top_bar' => ['text' => (string) ($website->setting('promo_bar_text', $site) ?? $website->setting('promo_text', $site) ?? __('Order online for pickup or delivery'))],
            'hero' => ['heading' => $website->copy('hero_headline', $site), 'text' => $website->copy('hero_subtext', $site), 'button' => $dessert ? __('Discover more') : __('Order Now'), 'button2' => $dessert ? __('Book a table') : __('Book a Table'), 'link' => '/menu', 'link2' => '/reservations'],
            'categories' => ['heading' => $dessert ? __('Featured categories') : __('Featured Food Categories'), 'subheading' => $dessert ? __('Sweet picks') : __('Menu')],
            'about' => ['heading' => $website->copy('about_title', $site), 'subheading' => $dessert ? __('About us') : __('Our story'), 'text' => $website->copy('about_text', $site), 'button' => __('Read our story'), 'link' => '/about'],
            'featured_slider' => ['heading' => $dessert ? __('Our special items') : $website->copy('featured_heading', $site), 'subheading' => $dessert ? __('Today’s specials') : __('From our kitchen')],
            'promo_banners' => ['heading' => __('Explore our menu and get 20% discount'), 'subheading' => __('We provide regular deals and offers')],
            'product_tabs' => ['heading' => $dessert ? __('Featured items') : __('Our featured dishes'), 'subheading' => $dessert ? __('Fresh from the counter') : __('Most loved'), 'button' => __('View full menu'), 'link' => '/menu'],
            'spotlight' => ['heading' => $dessert ? __('In the spotlight') : __('Chef’s spotlight'), 'subheading' => __('Flexible prices')],
            'testimonials' => ['heading' => $dessert ? __('What our guests say') : __('What Our Customers Say'), 'subheading' => $dessert ? __('Testimonials') : __('Reviews')],
            'blog' => ['heading' => $dessert ? __('Read our blog post') : __('Read Our Blog Post'), 'subheading' => $dessert ? __('From our kitchen') : __('Stories'), 'button' => __('Show all')],
            'events' => ['heading' => __('Tonight at :name', ['name' => tenant()?->name]), 'subheading' => __('What’s on')],
            'specials' => ['heading' => __('Specials & happy hour'), 'subheading' => __('Deals')],
            'drinks' => ['heading' => __('On tap'), 'subheading' => __('The bar'), 'text' => __('Ask your bartender for today’s taps.')],
            'game_day' => ['heading' => __('Watch the game'), 'subheading' => __('Every screen on'), 'button' => __('Upcoming big games')],
            'catering' => ['heading' => __('Parties & catering'), 'button' => __('Book a party'), 'button2' => __('Catering')],
            'gallery' => ['heading' => __('Inside the bar'), 'subheading' => __('The room')],
            'build_your_own' => ['heading' => __('Build your order'), 'subheading' => __('Your way')],
            'location_hours' => ['heading' => __('Location & hours'), 'subheading' => __('Visit us')],
        ];

        return $map[$key] ?? [];
    }

    public function hasImage(string $collection): bool
    {
        return app(Website::class)->site()->getMedia($collection)->isNotEmpty();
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
            'items' => SectionItems::clean($row['items'] ?? []),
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
