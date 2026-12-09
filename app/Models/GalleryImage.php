<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\LogsWebsiteActivity;
use App\Models\Concerns\TouchesWebsite;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Translatable\HasTranslations;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string|null $caption
 * @property bool $is_visible
 * @property int $sort
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class GalleryImage extends Model implements HasMedia
{
    use BelongsToTenant, HasTranslations, InteractsWithMedia, LogsWebsiteActivity, TouchesWebsite;

    /** @var list<string> */
    public array $translatable = ['caption'];

    protected $fillable = [
        'caption',
        'is_visible',
        'sort',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_visible' => 'boolean',
        ];
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('image')->useDisk(config('dinein.media_disk'))->singleFile()->acceptsMimeTypes(['image/png', 'image/jpeg', 'image/webp']);
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('web')->nonQueued()->format('webp')->width(1200);
        $this->addMediaConversion('thumb')->nonQueued()->format('webp')->width(480);
    }

    public function image(string $size = 'web'): ?string
    {
        return $this->getFirstMediaUrl('image', $size) ?: null;
    }
}
