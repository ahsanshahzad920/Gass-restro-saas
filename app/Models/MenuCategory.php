<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasPublicUlid;
use App\Models\Concerns\HasSlugFromName;
use App\Models\Concerns\TouchesWebsite;
use App\Models\Pivots\TenantPivot;
use Carbon\CarbonImmutable;
use Database\Factories\MenuCategoryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Translatable\HasTranslations;

/**
 * @property int $id
 * @property string $ulid
 * @property int $tenant_id
 * @property string $name
 * @property string|null $description
 * @property string $slug
 * @property bool $is_active
 * @property int $sort
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 */
class MenuCategory extends Model implements HasMedia
{
    /** @use HasFactory<MenuCategoryFactory> */
    use BelongsToTenant, HasFactory, HasPublicUlid, HasSlugFromName, HasTranslations, InteractsWithMedia, SoftDeletes, TouchesWebsite;

    /** @var list<string> */
    public array $translatable = ['name', 'description'];

    protected $fillable = [
        'name',
        'description',
        'slug',
        'is_active',
        'sort',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<MenuItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(MenuItem::class)->orderBy('sort');
    }

    /** @return HasMany<MenuSchedule, $this> */
    public function schedules(): HasMany
    {
        return $this->hasMany(MenuSchedule::class);
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('image')->useDisk(config('dinein.media_disk'))->singleFile()->acceptsMimeTypes(['image/png', 'image/jpeg', 'image/webp']);
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('card')->nonQueued()->format('webp')->width(640);
    }

    /** Web-sized photo for the public website, or null when none is uploaded. */
    public function photoUrl(): ?string
    {
        $media = $this->getFirstMedia('image');
        if ($media === null) {
            return null;
        }

        // Serve the original until the "card" conversion exists, so new uploads show without a queue worker.
        return $media->hasGeneratedConversion('card') ? $media->getUrl('card') : $media->getUrl();
    }

    /** @return BelongsToMany<Menu, $this, TenantPivot> */
    public function menus(): BelongsToMany
    {
        return $this->belongsToMany(Menu::class, 'menu_category_menu')->using(TenantPivot::class)->withPivot('sort');
    }
}
