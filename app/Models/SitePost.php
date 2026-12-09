<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\LogsWebsiteActivity;
use App\Models\Concerns\TouchesWebsite;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Translatable\HasTranslations;

/**
 * A restaurant blog post. Published when published_at is set and not in the future.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int|null $site_post_category_id
 * @property string $title
 * @property string $slug
 * @property string|null $excerpt
 * @property string|null $body
 * @property array<string, mixed>|null $seo
 * @property CarbonImmutable|null $published_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class SitePost extends Model implements HasMedia
{
    use BelongsToTenant, HasTranslations, InteractsWithMedia, LogsWebsiteActivity, TouchesWebsite;

    /** @var list<string> */
    public array $translatable = ['title', 'excerpt', 'body'];

    protected $fillable = ['site_post_category_id', 'title', 'slug', 'excerpt', 'body', 'seo', 'published_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['seo' => 'array', 'published_at' => 'datetime'];
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->whereNotNull('published_at')->where('published_at', '<=', now())->latest('published_at');
    }

    /** @return BelongsTo<SitePostCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(SitePostCategory::class, 'site_post_category_id');
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('cover')->useDisk(config('dinein.media_disk'))->singleFile()->acceptsMimeTypes(['image/png', 'image/jpeg', 'image/webp']);
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('web')->nonQueued()->format('webp')->width(1200);
    }

    public function image(): ?string
    {
        return $this->getFirstMediaUrl('cover', 'web') ?: null;
    }
}
