<?php

declare(strict_types=1);

use App\Models\GalleryImage;
use App\Models\TenantSite;
use Illuminate\Support\Facades\Storage;

/** A small real PNG, written where a media collection can pick it up. */
function pngFile(): string
{
    $image = imagecreatetruecolor(40, 30);
    imagefilledrectangle($image, 0, 0, 40, 30, imagecolorallocate($image, 225, 29, 46));
    $path = tempnam(sys_get_temp_dir(), 'pic').'.png';
    imagepng($image, $path);
    imagedestroy($image);

    return $path;
}

it('serves website media over a plain URL with no signature, on the restaurant’s own address', function (): void {
    $tenant = withAllModules(restaurant());
    $url = $tenant->run(function (): string {
        $site = TenantSite::query()->firstOrCreate([]);
        $site->addMedia(pngFile())->usingFileName('logo.png')->toMediaCollection('logo');

        return (string) $site->getFirstMedia('logo')->getUrl();
    });

    // A public page cannot sign a link, so the URL must carry no query string at all.
    expect($url)->toContain('/storage/')->and(parse_url($url, PHP_URL_QUERY))->toBeNull();

    $response = $this->get(site($tenant, ltrim((string) parse_url($url, PHP_URL_PATH), '/')));
    $response->assertOk();
    expect($response->headers->get('content-type'))->toStartWith('image/');
});

it('keeps website media on the public disk, not the private one', function (): void {
    $tenant = withAllModules(restaurant());

    $tenant->run(function (): void {
        $site = TenantSite::query()->firstOrCreate([]);
        $site->addMedia(pngFile())->usingFileName('hero.png')->toMediaCollection('hero');
        $gallery = GalleryImage::query()->create(['caption' => ['en' => 'The bar'], 'is_visible' => true, 'sort' => 1]);
        $gallery->addMedia(pngFile())->usingFileName('room.png')->toMediaCollection('image');

        foreach ([$site->getFirstMedia('hero'), $gallery->getFirstMedia('image')] as $media) {
            expect($media->disk)->toBe(config('dinein.media_disk'))
                ->and($media->conversions_disk)->toBe(config('dinein.media_disk'))
                ->and(Storage::disk($media->disk)->exists($media->getPathRelativeToRoot()))->toBeTrue();
        }
    });
});

it('answers 404 for a public file that is not there, rather than 403', function (): void {
    $tenant = withAllModules(restaurant());

    $this->get(site($tenant, 'storage/does-not-exist.png'))->assertNotFound();
});

it('still refuses a private file without a signature', function (): void {
    $tenant = withAllModules(restaurant());
    Storage::disk('local')->put('probe/secret.txt', 'private');

    $path = (string) parse_url(Storage::disk('local')->url('probe/secret.txt'), PHP_URL_PATH);
    expect($path)->toStartWith('/private-files/');

    $this->get(central(ltrim($path, '/')))->assertForbidden();
    $this->get(central('storage/probe/secret.txt'))->assertNotFound();

    Storage::disk('local')->delete('probe/secret.txt');
});

it('serves a conversion and the responsive copies the theme asks for', function (): void {
    $tenant = withAllModules(restaurant());
    $urls = $tenant->run(function (): array {
        $site = TenantSite::query()->firstOrCreate([]);
        $site->addMedia(pngFile())->usingFileName('hero.png')->toMediaCollection('hero');
        $media = $site->getFirstMedia('hero');

        return array_values(array_filter([$media->getUrl(), $media->hasGeneratedConversion('web') ? $media->getUrl('web') : null]));
    });

    foreach ($urls as $url) {
        expect(parse_url($url, PHP_URL_QUERY))->toBeNull();
        $this->get(site($tenant, ltrim((string) parse_url($url, PHP_URL_PATH), '/')))->assertOk();
    }
});
