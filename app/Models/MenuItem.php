<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasPublicUlid;
use App\Models\Concerns\HasSlugFromName;
use App\Models\Concerns\TouchesWebsite;
use App\Models\Pivots\TenantPivot;
use Carbon\CarbonImmutable;
use Database\Factories\MenuItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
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
 * @property int $menu_category_id
 * @property int|null $tax_id
 * @property string $name
 * @property string|null $description
 * @property string $search_name
 * @property string $slug
 * @property string|null $sku
 * @property int $price_minor
 * @property int|null $compare_at_minor
 * @property int|null $cost_minor
 * @property int|null $prep_minutes
 * @property int|null $calories
 * @property int $spice_level
 * @property bool|null $is_veg
 * @property bool $is_halal
 * @property int|null $serves
 * @property string|null $contains_note
 * @property string|null $model_glb
 * @property string|null $kitchen_station
 * @property bool $is_active
 * @property bool $is_featured
 * @property string|null $badge
 * @property bool $is_set_meal
 * @property CarbonImmutable|null $sold_out_until
 * @property int|null $stock
 * @property int $sort
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 */
class MenuItem extends Model implements HasMedia
{
    /** @use HasFactory<MenuItemFactory> */
    use BelongsToTenant, HasFactory, HasPublicUlid, HasSlugFromName, HasTranslations, InteractsWithMedia, SoftDeletes, TouchesWebsite;

    /** @var list<string> */
    public array $translatable = ['name', 'description'];

    protected $fillable = [
        'menu_category_id',
        'tax_id',
        'name',
        'description',
        'slug',
        'sku',
        'price_minor',
        'compare_at_minor',
        'cost_minor',
        'prep_minutes',
        'calories',
        'spice_level',
        'is_veg',
        'is_halal',
        'serves',
        'contains_note',
        'model_glb',
        'kitchen_station',
        'is_active',
        'is_featured',
        'badge',
        'is_set_meal',
        'sold_out_until',
        'stock',
        'sort',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $item): void {
            $locale = (string) config('app.fallback_locale');
            $names = $item->getTranslations('name');
            $item->search_name = mb_substr(mb_strtolower((string) ($names[$locale] ?? reset($names) ?: '')), 0, 191);
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_featured' => 'boolean',
            'is_set_meal' => 'boolean',
            'is_veg' => 'boolean',
            'is_halal' => 'boolean',
            'sold_out_until' => 'datetime',
        ];
    }

    /** @return BelongsTo<MenuCategory, $this> */
    public function menuCategory(): BelongsTo
    {
        return $this->belongsTo(MenuCategory::class);
    }

    /** @return BelongsTo<Tax, $this> */
    public function tax(): BelongsTo
    {
        return $this->belongsTo(Tax::class);
    }

    /** @return HasMany<MenuItemVariation, $this> */
    public function variations(): HasMany
    {
        return $this->hasMany(MenuItemVariation::class)->orderBy('sort');
    }

    /** @return HasMany<MenuSchedule, $this> */
    public function schedules(): HasMany
    {
        return $this->hasMany(MenuSchedule::class);
    }

    /** @return HasMany<OrderItem, $this> */
    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /** @return HasMany<Review, $this> */
    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    /** @return BelongsToMany<AddonGroup, $this, TenantPivot> */
    public function addonGroups(): BelongsToMany
    {
        return $this->belongsToMany(AddonGroup::class, 'addon_group_menu_item')->using(TenantPivot::class)->withPivot('sort')->orderByPivot('sort');
    }

    /** @return BelongsToMany<Allergen, $this, TenantPivot> */
    public function allergens(): BelongsToMany
    {
        return $this->belongsToMany(Allergen::class, 'allergen_menu_item')->using(TenantPivot::class);
    }

    /** @return BelongsToMany<DietaryTag, $this, TenantPivot> */
    public function dietaryTags(): BelongsToMany
    {
        return $this->belongsToMany(DietaryTag::class, 'dietary_tag_menu_item')->using(TenantPivot::class);
    }

    /** @return BelongsToMany<Branch, $this, TenantPivot> */
    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class, 'branch_menu_item')->using(TenantPivot::class)->withPivot(['is_available', 'price_minor']);
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('photo')->useDisk(config('dinein.media_disk'))->singleFile()->acceptsMimeTypes(['image/png', 'image/jpeg', 'image/webp']);
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('card')->nonQueued()->format('webp')->width(640);
    }

    /** Web-sized photo for the public website, or null when none is uploaded. */
    public function photoUrl(): ?string
    {
        $media = $this->getFirstMedia('photo');
        if ($media === null) {
            return null;
        }

        // Serve the original until the "card" conversion exists, so new uploads show without a queue worker.
        return $media->hasGeneratedConversion('card') ? $media->getUrl('card') : $media->getUrl();
    }

    /** @return HasMany<RecipeLine, $this> */
    public function recipeLines(): HasMany
    {
        return $this->hasMany(RecipeLine::class);
    }
}
