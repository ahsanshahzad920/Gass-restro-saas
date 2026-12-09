<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\LogsWebsiteActivity;
use App\Models\Concerns\TouchesWebsite;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Translatable\HasTranslations;

/**
 * One piece of website content of a given type: a hero slide, promo banner, testimonial, team member or FAQ.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $type
 * @property string $title
 * @property string|null $subtitle
 * @property string|null $body
 * @property string|null $link_label
 * @property string|null $link
 * @property array<string, mixed>|null $meta
 * @property CarbonImmutable|null $ends_at
 * @property bool $is_visible
 * @property int $sort
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class SiteBlock extends Model implements HasMedia
{
    use BelongsToTenant, HasTranslations, InteractsWithMedia, LogsWebsiteActivity, TouchesWebsite;

    public const array TYPES = ['hero', 'promo', 'testimonial', 'team', 'faq'];

    /** @var list<string> */
    public array $translatable = ['title', 'subtitle', 'body', 'link_label'];

    protected $fillable = ['type', 'title', 'subtitle', 'body', 'link_label', 'link', 'meta', 'ends_at', 'is_visible', 'sort'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['meta' => 'array', 'ends_at' => 'datetime', 'is_visible' => 'boolean'];
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeShown(Builder $query, string $type): Builder
    {
        return $query->where('type', $type)->where('is_visible', true)->orderBy('sort')->orderBy('id');
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('image')->useDisk(config('dinein.media_disk'))->singleFile()->acceptsMimeTypes(['image/png', 'image/jpeg', 'image/webp']);
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('web')->nonQueued()->format('webp')->width(1200);
    }

    public function image(): ?string
    {
        return $this->getFirstMediaUrl('image', 'web') ?: null;
    }
}
