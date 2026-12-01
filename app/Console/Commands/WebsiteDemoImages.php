<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\GalleryImage;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\SiteBlock;
use App\Models\Tenant;
use App\Support\Website\ThemeRegistry;
use App\Support\Website\Website;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Spatie\MediaLibrary\HasMedia;
use Throwable;

/**
 * Demo photos for a theme, saved to the demo restaurant's media library (WebP conversions are made
 * there). Photos come from the Unsplash or Pexels API (free licences that allow commercial use)
 * when UNSPLASH_ACCESS_KEY or PEXELS_API_KEY is set, with the author and source written to
 * docs/IMAGE_CREDITS.md. Without a key, clean placeholders are drawn in the theme colours.
 */
class WebsiteDemoImages extends Command
{
    protected $signature = 'website:demo-images {theme : masala, scoop or bite} {--restaurant=baobab-table : Restaurant slug}';

    protected $description = 'Put free-licence demo photos (or drawn placeholders) on a restaurant website for one theme';

    /** @var array<string, list<string>> */
    private const array SUBJECTS = [
        'masala' => ['chicken biryani', 'indian curry', 'karahi', 'naan bread', 'bbq skewers', 'masala chai', 'indian thali'],
        'scoop' => ['ice cream', 'waffles', 'cake slice', 'milkshake', 'cookies', 'donuts'],
        'bite' => ['burger', 'pizza', 'french fries', 'wrap sandwich', 'fried chicken', 'soft drink'],
    ];

    /** @var list<array{subject: string, source: string, author: string, licence: string}> */
    private array $credits = [];

    public function handle(ThemeRegistry $themes): int
    {
        $theme = $themes->find((string) $this->argument('theme'));
        $tenant = Tenant::query()->where('slug', (string) $this->option('restaurant'))->first();

        if ($theme === null || ! isset(self::SUBJECTS[$theme->key]) || $tenant === null) {
            $this->error('Unknown theme or restaurant. Themes with demo subjects: '.implode(', ', array_keys(self::SUBJECTS)));

            return self::FAILURE;
        }

        $dir = storage_path('app/demo-images/'.$theme->key);
        @mkdir($dir, 0775, true);
        $photos = [];
        foreach (self::SUBJECTS[$theme->key] as $i => $subject) {
            $photos[] = $this->fetch($subject, $dir.'/'.$i) ?? $this->placeholder($subject, $i, $dir.'/'.$i.'.png', $theme->defaults);
        }
        $portrait = $this->fetch('chef portrait', $dir.'/chef') ?? $this->placeholder('team', 0, $dir.'/chef.png', $theme->defaults, portrait: true);

        $tenant->run(function () use ($photos, $portrait): void {
            $n = count($photos);
            $attach = fn (HasMedia $model, string $file, string $collection) => $model->addMedia($file)->preservingOriginal()->toMediaCollection($collection);

            foreach (MenuCategory::query()->orderBy('sort')->get() as $i => $category) {
                $attach($category, $photos[$i % $n], 'image');
            }
            foreach (MenuItem::query()->orderBy('menu_category_id')->orderBy('sort')->get() as $i => $item) {
                $attach($item, $photos[$i % $n], 'photo');
            }
            foreach (SiteBlock::query()->whereIn('type', ['hero', 'promo'])->orderBy('type')->orderBy('sort')->get() as $i => $block) {
                $attach($block, $photos[$i % $n], 'image');
            }
            foreach (SiteBlock::query()->where('type', 'team')->get() as $block) {
                $attach($block, $portrait, 'image');
            }
            foreach (GalleryImage::query()->orderBy('sort')->get() as $i => $image) {
                $attach($image, $photos[($i + 2) % $n], 'image');
            }
            Website::bump();
        });

        $this->writeCredits($theme->key);
        $this->info(count($photos).' images saved to '.$tenant->name.' ('.($this->credits[0]['source'] === 'placeholder' ? 'drawn placeholders: set UNSPLASH_ACCESS_KEY or PEXELS_API_KEY for photos' : 'free-licence photos').').');

        return self::SUCCESS;
    }

    /** Downloads the best match from Unsplash, else Pexels. Null when no key is set or nothing is found. */
    private function fetch(string $subject, string $base): ?string
    {
        try {
            if ($key = config('services.unsplash.key')) {
                $hit = Http::timeout(20)->withHeaders(['Authorization' => 'Client-ID '.$key, 'Accept-Version' => 'v1'])
                    ->get('https://api.unsplash.com/search/photos', ['query' => $subject, 'per_page' => 1, 'orientation' => 'squarish', 'content_filter' => 'high'])->throw()->json('results.0');
                if (is_array($hit)) {
                    // Unsplash asks API users to report each download.
                    Http::timeout(10)->withHeaders(['Authorization' => 'Client-ID '.$key])->get((string) $hit['links']['download_location']);
                    $this->credits[] = ['subject' => $subject, 'source' => (string) $hit['links']['html'], 'author' => $hit['user']['name'].' ('.$hit['user']['links']['html'].')', 'licence' => 'Unsplash License, https://unsplash.com/license'];

                    return $this->save((string) $hit['urls']['regular'], $base.'.jpg');
                }
            }
            if ($key = config('services.pexels.key')) {
                $hit = Http::timeout(20)->withHeaders(['Authorization' => (string) $key])
                    ->get('https://api.pexels.com/v1/search', ['query' => $subject, 'per_page' => 1, 'orientation' => 'square'])->throw()->json('photos.0');
                if (is_array($hit)) {
                    $this->credits[] = ['subject' => $subject, 'source' => (string) $hit['url'], 'author' => $hit['photographer'].' ('.$hit['photographer_url'].')', 'licence' => 'Pexels License, https://www.pexels.com/license/'];

                    return $this->save((string) $hit['src']['large'], $base.'.jpg');
                }
            }
        } catch (Throwable $e) {
            $this->warn("Could not download “{$subject}”: ".$e->getMessage());
        }

        return null;
    }

    private function save(string $url, string $file): string
    {
        file_put_contents($file, Http::timeout(60)->get($url)->throw()->body());

        return $file;
    }

    /**
     * A clean drawn placeholder in the theme colours: a plate (or a person for the team), never a copied image.
     *
     * @param  array<string, string>  $colours
     */
    private function placeholder(string $subject, int $i, string $file, array $colours, bool $portrait = false): string
    {
        $rgb = fn (string $hex): array => sscanf(ltrim($hex, '#'), '%02x%02x%02x') ?: [0, 0, 0];
        $img = imagecreatetruecolor(1200, 900);
        imageantialias($img, true);
        $paint = fn (string $hex) => imagecolorallocate($img, ...$rgb($hex));
        $bg = $paint($colours['alt'] ?? '#f8f8f8');
        $primary = $paint($colours['primary'] ?? '#e48525');
        $accent = $paint($colours['accent'] ?? '#c8a06a');
        $white = $paint('#ffffff');
        imagefill($img, 0, 0, $bg);

        if ($portrait) {
            imagefilledellipse($img, 600, 360, 300, 300, $primary);
            imagefilledellipse($img, 600, 900, 640, 520, $primary);
            imagefilledellipse($img, 600, 360, 220, 220, $accent);
        } else {
            imagefilledellipse($img, 600, 470, 680, 680, $white);
            imagefilledellipse($img, 600, 470, 520, 520, $primary);
            // A different garnish for each subject, so the set does not look repeated.
            mt_srand(crc32($subject));
            for ($k = 0; $k < 5 + $i; $k++) {
                $r = mt_rand(40, 110);
                imagefilledellipse($img, mt_rand(430, 770), mt_rand(300, 640), $r, $r, $k % 2 ? $accent : $white);
            }
            imagesetthickness($img, 14);
            foreach ([520, 600, 680] as $x) {
                imagearc($img, $x, 120, 60, 120, 270, 90, $accent);
            }
        }
        imagepng($img, $file);
        imagedestroy($img);
        $this->credits[] = ['subject' => $subject, 'source' => 'placeholder', 'author' => 'Drawn by the website:demo-images command', 'licence' => 'Project artwork, no third-party rights'];

        return $file;
    }

    private function writeCredits(string $theme): void
    {
        $file = base_path('docs/IMAGE_CREDITS.md');
        $doc = is_file($file) ? (string) file_get_contents($file) : "# Image credits\n\nDemo images for the website themes, made by `php artisan website:demo-images {theme}`. No images from other templates or demo sites are used.\n";
        $rows = array_map(fn (array $c): string => '| '.$c['subject'].' | '.($c['source'] === 'placeholder' ? 'Drawn placeholder' : $c['source']).' | '.$c['author'].' | '.$c['licence'].' |', $this->credits);
        $section = "\n## ".ucfirst($theme)."\n\nGenerated ".now()->toDateString().".\n\n| Subject | Source | Author | Licence |\n|---|---|---|---|\n".implode("\n", $rows)."\n";
        $doc = preg_replace('/\n## '.ucfirst($theme).'\n.*?(?=\n## |\z)/s', '', $doc) ?? $doc;
        file_put_contents($file, rtrim($doc)."\n".$section);
    }
}
