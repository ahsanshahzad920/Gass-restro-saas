<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Translatable\HasTranslations;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string|null $tagline
 * @property string|null $about
 * @property array<array-key, mixed>|null $theme
 * @property array<array-key, mixed>|null $sections
 * @property array<array-key, mixed>|null $hero
 * @property array<array-key, mixed>|null $seo
 * @property array<array-key, mixed>|null $social_links
 * @property array<array-key, mixed>|null $locales
 * @property array<array-key, mixed>|null $ordering
 * @property array<array-key, mixed>|null $receipt
 * @property bool $is_published
 * @property string $theme_key
 * @property array<string, mixed>|null $branding
 * @property array<string, mixed>|null $settings
 * @property int $content_version
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class TenantSite extends Model implements HasMedia
{
    use BelongsToTenant, HasTranslations, InteractsWithMedia;

    protected static function booted(): void
    {
        // Any website change starts a new cache generation; old cached pages are never read again.
        static::saving(function (self $site): void {
            if ($site->exists && $site->isDirty() && ! $site->isDirty('content_version')) {
                $site->content_version++;
            }
        });
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        // WebP, resized, with responsive sizes (srcset) for every upload.
        $this->addMediaConversion('web')->withResponsiveImages()->performOnCollections('hero', 'about_image', 'flex_bg', 'hero_poster', 'game_image', 'party_image', 'catering_image')->nonQueued()->format('webp')->width(1920);
        $this->addMediaConversion('card')->withResponsiveImages()->performOnCollections('hero_images', 'about_cards', 'hero_floats')->nonQueued()->format('webp')->width(720);
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('logo')->useDisk(config('dinein.media_disk'))->singleFile()->acceptsMimeTypes(['image/png', 'image/jpeg', 'image/webp', 'image/svg+xml']);
        // Heritage layout images: hero collage (up to 6), about photo, about cards (3), offer image, set-meal band.
        // hero_floats: the Dessert hero's floating desserts (up to 4, transparent PNG/WebP).
        foreach (['hero_images', 'about_cards', 'hero_floats'] as $many) {
            $this->addMediaCollection($many)->useDisk(config('dinein.media_disk'))->acceptsMimeTypes(['image/png', 'image/jpeg', 'image/webp']);
        }
        foreach (['about_image', 'flex_bg'] as $one) {
            $this->addMediaCollection($one)->useDisk(config('dinein.media_disk'))->singleFile()->acceptsMimeTypes(['image/png', 'image/jpeg', 'image/webp']);
        }
        $this->addMediaCollection('hero')->useDisk(config('dinein.media_disk'))->singleFile()->acceptsMimeTypes(['image/png', 'image/jpeg', 'image/webp']);
        // The /menu page banner (Website → Appearance → Menu page).
        $this->addMediaCollection('menu_hero')->useDisk(config('dinein.media_disk'))->singleFile()->acceptsMimeTypes(['image/png', 'image/jpeg', 'image/webp']);
        // Sports bar hero: a short muted background video with its own poster frame.
        $this->addMediaCollection('hero_video')->useDisk(config('dinein.media_disk'))->singleFile()->acceptsMimeTypes(['video/mp4', 'video/webm']);
        $this->addMediaCollection('hero_poster')->useDisk(config('dinein.media_disk'))->singleFile()->acceptsMimeTypes(['image/png', 'image/jpeg', 'image/webp']);
        // Sports bar sections: the TV wall photo and the party / catering cards.
        foreach (['game_image', 'party_image', 'catering_image'] as $one) {
            $this->addMediaCollection($one)->useDisk(config('dinein.media_disk'))->singleFile()->acceptsMimeTypes(['image/png', 'image/jpeg', 'image/webp']);
        }
        $this->addMediaCollection('favicon')->useDisk(config('dinein.media_disk'))->singleFile()->acceptsMimeTypes(['image/png', 'image/x-icon', 'image/svg+xml', 'image/vnd.microsoft.icon']);
    }

    /** @var list<string> */
    public array $translatable = ['tagline', 'about'];

    protected $fillable = [
        'tagline',
        'about',
        'theme',
        'sections',
        'hero',
        'seo',
        'social_links',
        'locales',
        'ordering',
        'receipt',
        'is_published',
        'theme_key',
        'branding',
        'settings',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'theme' => 'array',
            'sections' => 'array',
            'hero' => 'array',
            'seo' => 'array',
            'social_links' => 'array',
            'locales' => 'array',
            'ordering' => 'array',
            'receipt' => 'array',
            'is_published' => 'boolean',
            'branding' => 'array',
            'settings' => 'array',
        ];
    }
}
