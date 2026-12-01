<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\GalleryImage;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\SiteBlock;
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
 * Each dish is searched by its own name on Unsplash (UNSPLASH_ACCESS_KEY) or Pexels (PEXELS_API_KEY),
 * both free licences that allow commercial use. Downloads are cached in storage/app/demo-images with
 * their credit, so running again costs no API calls. Credits go to docs/IMAGE_CREDITS.md.
 * Without a key, or when a search finds nothing, clean placeholders are drawn in the theme colours.
 */
class WebsiteDemoImages extends Command
{
    protected $signature = 'website:demo-images {theme : heritage, dessert or fastfood} {--restaurant= : Restaurant slug (default: the theme demo)}';

    protected $description = 'Put free-licence demo photos (or drawn placeholders) on a theme demo restaurant';

    /** @var array<string, array{restaurant: string, hint: string, subjects: list<string>}> */
    private const array THEMES = [
        'heritage' => ['restaurant' => 'saffron-house', 'hint' => 'top view', 'subjects' => ['chicken biryani', 'indian curry', 'naan bread', 'kebab grill', 'masala chai', 'indian thali']],
        'dessert' => ['restaurant' => 'sweet-swirl', 'hint' => 'dessert', 'subjects' => ['ice cream cone', 'waffles dessert', 'cake slice', 'milkshake', 'cookies', 'donuts']],
        'fastfood' => ['restaurant' => 'stackd-burgers', 'hint' => 'food', 'subjects' => ['smash burger', 'pizza slice', 'french fries', 'wrap sandwich', 'fried chicken', 'soft drink']],
    ];

    /** @var array<string, array{subject: string, source: string, author: string, licence: string}> */
    private array $credits = [];

    /** @var array<string, string> */
    private array $colours = [];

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
        @mkdir(storage_path('app/demo-images'), 0775, true);

        $tenant->run(function () use ($config): void {
            $items = MenuItem::query()->orderBy('menu_category_id')->orderBy('sort')->get();
            $attach = fn (HasMedia $model, string $file, string $collection) => $model->addMedia($file)->preservingOriginal()->toMediaCollection($collection);

            $photos = [];
            foreach ($items as $i => $item) {
                $photos[$item->id] = $this->photo($item->getTranslation('name', 'en').' '.$config['hint'], $i) ?? $this->photo($config['subjects'][$i % count($config['subjects'])], $i) ?? $this->placeholder($item->getTranslation('name', 'en'), $i);
                $attach($item, $photos[$item->id], 'photo');
            }
            $all = array_values($photos) ?: [$this->placeholder('plate', 0)];
            foreach (MenuCategory::query()->orderBy('sort')->get() as $i => $category) {
                $first = $items->firstWhere('menu_category_id', $category->id);
                $attach($category, $first ? $photos[$first->id] : $all[$i % count($all)], 'image');
            }
            foreach (SiteBlock::query()->whereIn('type', ['hero', 'promo'])->orderBy('sort')->get() as $i => $block) {
                $attach($block, $all[$i % count($all)], 'image');
            }
            $chef = $this->photo('chef portrait kitchen', 99) ?? $this->placeholder('team', 0, portrait: true);
            foreach (SiteBlock::query()->where('type', 'team')->get() as $block) {
                $attach($block, $chef, 'image');
            }
            foreach (GalleryImage::query()->orderBy('sort')->get() as $i => $image) {
                $attach($image, $all[($i * 2 + 1) % count($all)], 'image');
            }
            $featured = $items->firstWhere('is_featured', true) ?? $items->first();
            if ($featured !== null) {
                $attach(TenantSite::query()->firstOrCreate([]), $photos[$featured->id], 'hero');
            }
            Website::bump();
        });

        $this->writeCredits($theme->key);
        $drawn = count(array_filter($this->credits, fn ($c) => $c['source'] === 'placeholder'));
        $this->info(count($this->credits).' images for '.$tenant->name.($drawn > 0 ? " ({$drawn} drawn placeholders)" : ' (all free-licence photos)').'.');

        return self::SUCCESS;
    }

    /** A cached photo for the subject or a fresh download; null when neither is possible. */
    private function photo(string $subject, int $i): ?string
    {
        $file = storage_path('app/demo-images/'.Str::slug($subject).'.jpg');
        $meta = $file.'.json';
        if (is_file($file) && is_file($meta)) {
            $this->credits[$subject] = (array) json_decode((string) file_get_contents($meta), true) + ['subject' => $subject];

            return $file;
        }

        $credit = $this->download($subject, $file);
        if ($credit !== null) {
            file_put_contents($meta, (string) json_encode($credit));
            $this->credits[$subject] = $credit;

            return $file;
        }

        return null;
    }

    /** @return array{subject: string, source: string, author: string, licence: string}|null */
    private function download(string $subject, string $file): ?array
    {
        try {
            if ($key = config('services.unsplash.key')) {
                $hit = Http::timeout(20)->withHeaders(['Authorization' => 'Client-ID '.$key, 'Accept-Version' => 'v1'])
                    ->get('https://api.unsplash.com/search/photos', ['query' => $subject, 'per_page' => 1, 'content_filter' => 'high'])->throw()->json('results.0');
                if (is_array($hit)) {
                    // Unsplash asks API users to report each download.
                    Http::timeout(10)->withHeaders(['Authorization' => 'Client-ID '.$key])->get((string) $hit['links']['download_location']);
                    file_put_contents($file, Http::timeout(60)->get((string) $hit['urls']['regular'])->throw()->body());

                    return ['subject' => $subject, 'source' => (string) $hit['links']['html'], 'author' => $hit['user']['name'].' ('.$hit['user']['links']['html'].')', 'licence' => 'Unsplash License, https://unsplash.com/license'];
                }
            }
            if ($key = config('services.pexels.key')) {
                $hit = Http::timeout(20)->withHeaders(['Authorization' => (string) $key])->get('https://api.pexels.com/v1/search', ['query' => $subject, 'per_page' => 1])->throw()->json('photos.0');
                if (is_array($hit)) {
                    file_put_contents($file, Http::timeout(60)->get((string) $hit['src']['large'])->throw()->body());

                    return ['subject' => $subject, 'source' => (string) $hit['url'], 'author' => $hit['photographer'].' ('.$hit['photographer_url'].')', 'licence' => 'Pexels License, https://www.pexels.com/license/'];
                }
            }
        } catch (Throwable $e) {
            $this->warn("No photo for “{$subject}”: ".$e->getMessage());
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
        $this->credits[$subject] = ['subject' => $subject, 'source' => 'placeholder', 'author' => 'Drawn by website:demo-images', 'licence' => 'Project artwork, no third-party rights'];

        return $file;
    }

    private function writeCredits(string $theme): void
    {
        $file = base_path('docs/IMAGE_CREDITS.md');
        $doc = is_file($file) ? (string) file_get_contents($file) : "# Image credits\n\nDemo images for the website themes, made by `php artisan website:demo-images {theme}`. No images from other templates or demo sites are used.\n";
        $rows = array_map(fn (array $c): string => '| '.$c['subject'].' | '.($c['source'] === 'placeholder' ? 'Drawn placeholder' : $c['source']).' | '.$c['author'].' | '.$c['licence'].' |', array_values($this->credits));
        $section = "\n## ".ucfirst($theme)."\n\nGenerated ".now()->toDateString().".\n\n| Subject | Source | Author | Licence |\n|---|---|---|---|\n".implode("\n", $rows)."\n";
        $doc = preg_replace('/\n## '.ucfirst($theme).'\n.*?(?=\n## |\z)/s', '', $doc) ?? $doc;
        file_put_contents($file, rtrim($doc)."\n".$section);
    }
}
