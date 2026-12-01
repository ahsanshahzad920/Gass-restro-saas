<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\GalleryImage;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\SiteBlock;
use App\Models\SitePost;
use App\Models\Tenant;
use App\Models\TenantSite;
use App\Support\Website\ThemeRegistry;
use App\Support\Website\Website;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\HasMedia;
use Throwable;

/**
 * Demo photos for a theme's demo restaurant, saved through the media library (WebP conversions).
 * Every dish, category, about card, blog post and the set-meal band gets its own search (explicit
 * queries where the dish name alone finds the wrong food). One restaurant never shows the same
 * photo twice (deduped by source id), and results about alcohol or pork are skipped. Downloads are
 * cached with their credit; --fresh downloads again. Credits go to docs/IMAGE_CREDITS.md.
 * Without UNSPLASH_ACCESS_KEY / PEXELS_API_KEY, or when the API limit is hit, placeholders are drawn.
 */
class WebsiteDemoImages extends Command
{
    protected $signature = 'website:demo-images {theme : heritage, dessert or fastfood} {--restaurant= : Restaurant slug (default: the theme demo)} {--fresh : Download every photo again}';

    protected $description = 'Put free-licence demo photos (or drawn placeholders) on a theme demo restaurant';

    private const array BANNED = ['alcohol', 'wine', 'beer', 'whisky', 'whiskey', 'cocktail', 'bar', 'pub', 'pork', 'bacon', 'ham', 'liquor', 'vodka', 'champagne'];

    /** @var array<string, array{restaurant: string, hint: string, items: array<string, string>, categories: array<string, string>, about: list<string>, blog: list<string>, band: string|null}> */
    private const array THEMES = [
        'heritage' => [
            'restaurant' => 'saffron-house', 'hint' => 'top view',
            'items' => [
                'Chicken Dum Biryani' => 'chicken biryani bowl', 'Butter Chicken' => 'butter chicken curry bowl', 'Lamb Nihari' => 'nihari curry',
                'Jollof Rice' => 'jollof rice plate', 'Suya Skewers' => 'beef skewers grill', 'Tandoori Lamb Chops' => 'tandoori lamb chops',
                'Chana Masala' => 'chickpea curry bowl', 'Garlic Naan' => 'garlic naan bread indian', 'Cucumber Raita' => 'raita bowl', 'Mango Lassi' => 'mango lassi glass',
                'Masala Chai' => 'masala chai tea glass', 'Vegetable Biryani' => 'vegetable biryani', 'Biryani Feast' => 'indian thali biryani',
                'Nihari Night' => 'curry with naan dinner', 'Grill Platter for Two' => 'mixed grill platter kebab',
            ],
            'categories' => ['Biryani & Rice' => 'biryani', 'Biryani' => 'biryani', 'Curry' => 'chicken curry bowl', 'Grill' => 'tandoori chicken', 'Breads' => 'naan bread basket', 'Sides' => 'raita salad bowl', 'Drinks' => 'mango lassi', 'Set Meals' => 'indian thali'],
            'about' => ['food delivery bag', 'indian spices market', 'restaurant table setting'],
            'blog' => ['biryani pot', 'indian spices', 'catering buffet'],
            'band' => 'indian food dark table',
            // Exact photos chosen by hand where searches return the wrong food.
            'pins' => ['Lamb Nihari' => 'RVWHhDVjBNI', 'Masala Chai' => 'gXYwwTQ_tZw', 'Category: Sides' => '_Uqj5BQb-mw', 'Category: Drinks' => 'MpKPq9sWYSM'],
        ],
        'dessert' => ['restaurant' => 'sweet-swirl', 'hint' => 'dessert', 'items' => [], 'categories' => [], 'about' => [], 'blog' => [], 'band' => null],
        'fastfood' => ['restaurant' => 'stackd-burgers', 'hint' => 'food', 'items' => [], 'categories' => [], 'about' => [], 'blog' => [], 'band' => null],
    ];

    /** @var array<string, array<string, string>> */
    private array $credits = [];

    /** @var array<string, string> slot label => pinned Unsplash photo id */
    private array $pins = [];

    /** @var array<string, true> source ids already used for this restaurant */
    private array $used = [];

    /** @var array<string, string> */
    private array $colours = [];

    /** @var list<array{0: string, 1: string, 2: string}> */
    private array $table = [];

    public function handle(ThemeRegistry $themes): int
    {
        $theme = $themes->find((string) $this->argument('theme'));
        $config = $theme !== null ? (self::THEMES[$theme->key] ?? null) : null;
        $tenant = Tenant::query()->where('slug', (string) ($this->option('restaurant') ?: ($config['restaurant'] ?? '')))->first();

        if ($theme === null || $config === null || $tenant === null) {
            $this->error('Unknown theme or restaurant. Themes: '.implode(', ', array_keys(self::THEMES)).'. Run the DemoSeeder first.');

            return self::FAILURE;
        }
        $this->colours = $theme->defaults;
        $this->pins = (array) ($config['pins'] ?? []);
        @mkdir(storage_path('app/demo-images'), 0775, true);

        $tenant->run(function () use ($config): void {
            $attach = fn (HasMedia $model, string $file, string $collection) => $model->addMedia($file)->preservingOriginal()->toMediaCollection($collection);
            $photo = fn (string $label, string $query, int $i, bool $portrait = false): string => $this->photo($label, $query) ?? $this->placeholder($label, $i, $portrait);

            $items = MenuItem::query()->orderBy('menu_category_id')->orderBy('sort')->get();
            $photos = [];
            foreach ($items as $i => $item) {
                $name = $item->getTranslation('name', 'en');
                $photos[$item->id] = $photo($name, $config['items'][$name] ?? $name.' '.$config['hint'], $i);
                $attach($item, $photos[$item->id], 'photo');
            }
            foreach (MenuCategory::query()->orderBy('sort')->get() as $i => $category) {
                $name = $category->getTranslation('name', 'en');
                $attach($category, $photo('Category: '.$name, $config['categories'][$name] ?? $name.' '.$config['hint'], 50 + $i), 'image');
            }

            $site = TenantSite::query()->firstOrCreate([]);
            if ($config['about'] !== []) {
                $site->clearMediaCollection('about_cards');
                foreach ($config['about'] as $i => $query) {
                    $attach($site, $photo('About card '.($i + 1), $query, 70 + $i), 'about_cards');
                }
                $attach($site, $photo('About photo', 'indian restaurant interior', 75), 'about_image');
            }
            if ($config['band'] !== null) {
                $attach($site, $photo('Set-meal band', $config['band'], 76), 'flex_bg');
            }
            foreach (SitePost::query()->published()->get() as $i => $post) {
                if (isset($config['blog'][$i])) {
                    $attach($post, $photo('Blog: '.$post->getTranslation('title', 'en'), $config['blog'][$i], 80 + $i), 'cover');
                }
            }

            // Hero, banners, gallery and team may reuse dish photos (they are not dish or category tiles).
            $all = array_values($photos) ?: [$this->placeholder('plate', 0)];
            foreach (SiteBlock::query()->whereIn('type', ['hero', 'promo'])->orderBy('sort')->get() as $i => $block) {
                $attach($block, $all[$i % count($all)], 'image');
            }
            $chef = $photo('Team', 'chef portrait kitchen', 99, true);
            foreach (SiteBlock::query()->where('type', 'team')->get() as $block) {
                $attach($block, $chef, 'image');
            }
            foreach (GalleryImage::query()->orderBy('sort')->get() as $i => $image) {
                $attach($image, $all[($i * 2 + 1) % count($all)], 'image');
            }
            $featured = $items->firstWhere('is_featured', true) ?? $items->first();
            if ($featured !== null) {
                $attach($site, $photos[$featured->id], 'hero');
            }
            Website::bump();
        });

        $this->writeCredits($theme->key);
        $this->table(['Used for', 'Source id', 'Description'], $this->table);
        $drawn = count(array_filter($this->table, fn ($r) => $r[1] === 'placeholder'));
        $this->info(count($this->table).' images for '.$tenant->name.($drawn > 0 ? " ({$drawn} drawn placeholders: API limit or no result; run again later)" : ' (all free-licence photos)').'.');

        return self::SUCCESS;
    }

    /** A cached or freshly downloaded photo not used before for this restaurant; null when none. */
    private function photo(string $label, string $query): ?string
    {
        if (isset($this->pins[$label])) {
            $query = 'pin '.$this->pins[$label];
        }
        $file = storage_path('app/demo-images/'.Str::slug($query).'.jpg');
        $meta = $file.'.json';
        if ($this->option('fresh') && ! isset($this->credits['fresh:'.$query])) {
            @unlink($file);
            @unlink($meta);
            $this->credits['fresh:'.$query] = [];
        }
        if (is_file($file) && is_file($meta)) {
            $credit = (array) json_decode((string) file_get_contents($meta), true);
            if (isset($credit['id']) && ! isset($this->used[$credit['id']])) {
                return $this->remember($label, $credit, $file);
            }
        }

        $credit = $this->download($query, $file);
        if ($credit === null) {
            return null;
        }
        file_put_contents($meta, (string) json_encode($credit));

        return $this->remember($label, $credit, $file);
    }

    /** @param array<string, string> $credit */
    private function remember(string $label, array $credit, string $file): string
    {
        $this->used[$credit['id']] = true;
        $this->credits[$label] = ['subject' => $label] + $credit;
        $this->table[] = [$label, $credit['id'], Str::limit($credit['about'] ?? '', 60)];

        return $file;
    }

    /**
     * Unsplash first, then Pexels (when PEXELS_API_KEY is set). On a rate limit (403/429) or a timeout
     * it backs off 2 s, 5 s and 10 s before giving up on this slot.
     *
     * @return array<string, string>|null
     */
    private function download(string $query, string $file): ?array
    {
        foreach ([0, 2, 5, 10] as $wait) {
            if ($wait > 0) {
                sleep($wait);
            }
            $limited = false;
            foreach (['unsplash', 'pexels'] as $provider) {
                try {
                    $hit = $this->fromProvider($provider, $query, $file);
                    if ($hit !== null) {
                        return $hit;
                    }
                } catch (Throwable $e) {
                    $limited = $limited || str_contains($e->getMessage(), '403') || str_contains($e->getMessage(), '429') || str_contains($e->getMessage(), 'timed out');
                    $this->warn("{$provider}: “{$query}”: ".Str::limit($e->getMessage(), 90));
                }
            }
            if (! $limited) {
                return null;
            }
        }

        return null;
    }

    /** @return array<string, string>|null */
    private function fromProvider(string $provider, string $query, string $file): ?array
    {
        $ok = function (string $id, string $text): bool {
            $words = preg_split('/[^a-z]+/', mb_strtolower($text)) ?: [];

            return ! isset($this->used[$id]) && array_intersect($words, self::BANNED) === [];
        };
        if ($provider === 'unsplash' && ($key = config('services.unsplash.key'))) {
            $results = str_starts_with($query, 'pin ')
                ? [Http::timeout(25)->withHeaders(['Authorization' => 'Client-ID '.$key, 'Accept-Version' => 'v1'])->get('https://api.unsplash.com/photos/'.substr($query, 4))->throw()->json()]
                : (array) Http::timeout(25)->withHeaders(['Authorization' => 'Client-ID '.$key, 'Accept-Version' => 'v1'])
                    ->get('https://api.unsplash.com/search/photos', ['query' => $query, 'per_page' => 15, 'content_filter' => 'high'])->throw()->json('results');
            foreach ($results as $hit) {
                $about = trim(($hit['alt_description'] ?? '').' '.($hit['description'] ?? '').' '.implode(' ', array_column((array) ($hit['tags'] ?? []), 'title')).' '.($hit['slug'] ?? ''));
                if (! $ok('unsplash:'.$hit['id'], $about)) {
                    continue;
                }
                // Unsplash asks API users to report each download.
                Http::timeout(10)->withHeaders(['Authorization' => 'Client-ID '.$key])->get((string) $hit['links']['download_location']);
                file_put_contents($file, Http::timeout(60)->get((string) $hit['urls']['regular'])->throw()->body());

                return ['id' => 'unsplash:'.$hit['id'], 'about' => (string) ($hit['alt_description'] ?? $query), 'source' => (string) $hit['links']['html'], 'author' => $hit['user']['name'].' ('.$hit['user']['links']['html'].')', 'licence' => 'Unsplash License, https://unsplash.com/license'];
            }
        }
        if ($provider === 'pexels' && ($key = config('services.pexels.key'))) {
            $results = (array) Http::timeout(25)->withHeaders(['Authorization' => (string) $key])->get('https://api.pexels.com/v1/search', ['query' => $query, 'per_page' => 15])->throw()->json('photos');
            foreach ($results as $hit) {
                if (! $ok('pexels:'.$hit['id'], (string) ($hit['alt'] ?? ''))) {
                    continue;
                }
                file_put_contents($file, Http::timeout(60)->get((string) $hit['src']['large'])->throw()->body());

                return ['id' => 'pexels:'.$hit['id'], 'about' => (string) ($hit['alt'] ?? $query), 'source' => (string) $hit['url'], 'author' => $hit['photographer'].' ('.$hit['photographer_url'].')', 'licence' => 'Pexels License, https://www.pexels.com/license/'];
            }
        }

        return null;
    }

    /** A clean drawn placeholder in the theme colours: a plate (or a person for the team). */
    private function placeholder(string $subject, int $i, bool $portrait = false): string
    {
        $file = storage_path('app/demo-images/placeholder-'.Str::slug($subject).'.png');
        $rgb = fn (string $hex): array => sscanf(ltrim($hex, '#'), '%02x%02x%02x') ?: [0, 0, 0];
        $img = imagecreatetruecolor(1200, 900);
        $paint = fn (string $hex) => imagecolorallocate($img, ...$rgb($hex));
        imagefill($img, 0, 0, $paint($this->colours['alt'] ?? '#f8f8f8'));
        $primary = $paint($this->colours['primary'] ?? '#c2410c');
        $accent = $paint($this->colours['accent'] ?? '#0f766e');
        $white = $paint('#ffffff');
        if ($portrait) {
            imagefilledellipse($img, 600, 360, 300, 300, $primary);
            imagefilledellipse($img, 600, 900, 640, 520, $primary);
        } else {
            imagefilledellipse($img, 600, 470, 680, 680, $white);
            imagefilledellipse($img, 600, 470, 520, 520, $primary);
            mt_srand(crc32($subject));
            for ($k = 0; $k < 5 + $i % 4; $k++) {
                $r = mt_rand(40, 110);
                imagefilledellipse($img, mt_rand(430, 770), mt_rand(300, 640), $r, $r, $k % 2 ? $accent : $white);
            }
        }
        imagepng($img, $file);
        imagedestroy($img);
        $this->credits[$subject] = ['subject' => $subject, 'id' => 'placeholder', 'source' => 'placeholder', 'author' => 'Drawn by website:demo-images', 'licence' => 'Project artwork, no third-party rights'];
        $this->table[] = [$subject, 'placeholder', 'drawn placeholder'];

        return $file;
    }

    private function writeCredits(string $theme): void
    {
        $file = base_path('docs/IMAGE_CREDITS.md');
        $doc = is_file($file) ? (string) file_get_contents($file) : "# Image credits\n\nDemo images for the website themes, made by `php artisan website:demo-images {theme}`. No images from other templates or demo sites are used.\n";
        $credits = array_filter($this->credits, fn (array $c): bool => isset($c['source']));
        $rows = array_map(fn (array $c): string => '| '.$c['subject'].' | '.($c['source'] === 'placeholder' ? 'Drawn placeholder' : $c['source']).' | '.$c['author'].' | '.$c['licence'].' |', array_values($credits));
        $section = "\n## ".ucfirst($theme)."\n\nGenerated ".now()->toDateString().".\n\n| Used for | Source | Author | Licence |\n|---|---|---|---|\n".implode("\n", $rows)."\n";
        $doc = preg_replace('/\n## '.ucfirst($theme).'\n.*?(?=\n## |\z)/s', '', $doc) ?? $doc;
        file_put_contents($file, rtrim($doc)."\n".$section);
    }
}
