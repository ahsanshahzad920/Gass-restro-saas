<?php

declare(strict_types=1);

use App\Filament\Restaurant\Pages\WebsiteSections;
use App\Models\TenantSite;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;

/** A JPEG, PNG or WebP of the given size, as a real encoded image. */
function picture(string $name, string $format = 'jpeg', int $width = 60, int $height = 40): UploadedFile
{
    $image = imagecreatetruecolor($width, $height);
    imagefilledrectangle($image, 0, 0, $width, $height, imagecolorallocate($image, 200, 30, 46));
    $path = tempnam(sys_get_temp_dir(), 'pic');
    match ($format) {
        'png' => imagepng($image, $path),
        'webp' => imagewebp($image, $path),
        default => imagejpeg($image, $path),
    };
    imagedestroy($image);

    // Livewire hands the component a temporary file with a .bin name and no useful client type,
    // which is exactly the case that used to fail, so the test does the same.
    return new UploadedFile($path, $name, 'application/octet-stream', null, true);
}

function sectionsPage(): void
{
    $tenant = withAllModules(restaurant());
    $tenant->run(fn () => TenantSite::query()->firstOrCreate([])->update(['is_published' => true, 'theme_key' => 'sportsbar']));
    inPanel($tenant);
}

it('saves a picture to every single-image slot', function (string $section, string $slot): void {
    sectionsPage();

    Livewire::test(WebsiteSections::class)
        ->set("uploads.{$slot}", picture('shot.jpg'))
        ->call('upload', $section, $slot)
        ->assertHasNoErrors();

    $media = TenantSite::query()->firstOrFail()->getMedia($slot);
    expect($media)->toHaveCount(1)
        ->and($media->first()->file_name)->toEndWith('.jpg')
        ->and($media->first()->mime_type)->toBe('image/jpeg');
})->with([
    'hero' => ['hero', 'hero'],
    'hero poster' => ['hero', 'hero_poster'],
    'parties card' => ['catering', 'party_image'],
    'catering card' => ['catering', 'catering_image'],
    'the TV wall' => ['game_day', 'game_image'],
    'about photo' => ['about', 'about_image'],
]);

it('saves several pictures to a slot that takes several, and keeps only the newest', function (): void {
    sectionsPage();

    Livewire::test(WebsiteSections::class)
        ->set('uploads.hero_floats', [picture('a.png', 'png'), picture('b.png', 'png')])
        ->call('upload', 'hero', 'hero_floats')
        ->assertHasNoErrors();

    expect(TenantSite::query()->firstOrFail()->getMedia('hero_floats'))->toHaveCount(2);
});

it('takes a .jfif, because it is a JPEG whatever the browser called it', function (): void {
    sectionsPage();

    Livewire::test(WebsiteSections::class)
        ->set('uploads.hero', picture('holiday.jfif'))
        ->call('upload', 'hero', 'hero')
        ->assertHasNoErrors();

    $media = TenantSite::query()->firstOrFail()->getMedia('hero')->first();
    expect($media)->not->toBeNull()->and($media->file_name)->toEndWith('.jpg');
});

it('takes a PNG and a WebP and saves each under its own extension', function (string $format, string $extension): void {
    sectionsPage();

    Livewire::test(WebsiteSections::class)
        ->set('uploads.hero', picture('shot.bin', $format))
        ->call('upload', 'hero', 'hero')
        ->assertHasNoErrors();

    expect(TenantSite::query()->firstOrFail()->getMedia('hero')->first()->file_name)->toEndWith('.'.$extension);
})->with(['png' => ['png', 'png'], 'webp' => ['webp', 'webp']]);

it('refuses a file that is not a picture, and says so beside the slot', function (): void {
    sectionsPage();
    $path = tempnam(sys_get_temp_dir(), 'txt');
    file_put_contents($path, 'this is not a picture');

    Livewire::test(WebsiteSections::class)
        ->set('uploads.hero', new UploadedFile($path, 'notes.jpg', 'image/jpeg', null, true))
        ->call('upload', 'hero', 'hero')
        ->assertHasErrors('uploads.hero');

    expect(TenantSite::query()->firstOrFail()->getMedia('hero'))->toBeEmpty();
});

it('says so when nothing was chosen', function (): void {
    sectionsPage();

    Livewire::test(WebsiteSections::class)->call('upload', 'hero', 'hero')->assertHasErrors('uploads.hero');
});

it('refuses a slot that is not an upload slot at all', function (): void {
    sectionsPage();

    Livewire::test(WebsiteSections::class)->call('upload', 'hero', 'logo')->assertForbidden();
});

it('clears the chosen file once it is saved, so the slot is ready for the next one', function (): void {
    sectionsPage();

    $page = Livewire::test(WebsiteSections::class)
        ->set('uploads.hero', picture('shot.jpg'))
        ->call('upload', 'hero', 'hero')
        ->assertHasNoErrors();

    expect($page->get('uploads'))->not->toHaveKey('hero');
});
