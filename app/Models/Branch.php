<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasPublicUlid;
use App\Models\Pivots\TenantPivot;
use Carbon\CarbonImmutable;
use Database\Factories\BranchFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * @property int $id
 * @property string $ulid
 * @property int $tenant_id
 * @property string $name
 * @property string $slug
 * @property bool $is_default
 * @property bool $is_active
 * @property string|null $timezone
 * @property string $business_day_cutoff
 * @property string|null $tax_number
 * @property string|null $receipt_header
 * @property string|null $receipt_footer
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $address_line1
 * @property string|null $address_line2
 * @property string|null $city
 * @property string|null $region
 * @property string|null $postal_code
 * @property string|null $country_code
 * @property string|null $latitude
 * @property string|null $longitude
 * @property bool $accepts_delivery
 * @property bool $accepts_pickup
 * @property bool $accepts_dine_in
 * @property bool $accepts_reservations
 * @property int $default_prep_minutes
 * @property CarbonImmutable|null $paused_until
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 * @property-read int|null $default_guard
 */
class Branch extends Model implements HasMedia
{
    /** @use HasFactory<BranchFactory> */
    use BelongsToTenant, HasFactory, HasPublicUlid, InteractsWithMedia, LogsActivity, SoftDeletes;

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('logo')->useDisk(config('dinein.media_disk'))->singleFile()->acceptsMimeTypes(['image/png', 'image/jpeg', 'image/webp']);
    }

    /**
     * Staff limited to this branch.
     *
     * @return BelongsToMany<Membership, $this, TenantPivot>
     */
    public function staff(): BelongsToMany
    {
        return $this->belongsToMany(Membership::class)->using(TenantPivot::class);
    }

    protected $fillable = [
        'name',
        'slug',
        'is_default',
        'is_active',
        'timezone',
        'business_day_cutoff',
        'tax_number',
        'receipt_header',
        'receipt_footer',
        'phone',
        'email',
        'address_line1',
        'address_line2',
        'city',
        'region',
        'postal_code',
        'country_code',
        'latitude',
        'longitude',
        'accepts_delivery',
        'accepts_pickup',
        'accepts_dine_in',
        'accepts_reservations',
        'default_prep_minutes',
        'paused_until',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'is_active' => 'boolean',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'accepts_delivery' => 'boolean',
            'accepts_pickup' => 'boolean',
            'accepts_dine_in' => 'boolean',
            'accepts_reservations' => 'boolean',
            'paused_until' => 'datetime',
        ];
    }

    /** @return HasMany<OpeningHour, $this> */
    public function openingHours(): HasMany
    {
        return $this->hasMany(OpeningHour::class);
    }

    /** @return HasMany<SpecialHour, $this> */
    public function specialHours(): HasMany
    {
        return $this->hasMany(SpecialHour::class);
    }

    /** @return HasMany<DeliveryZone, $this> */
    public function deliveryZones(): HasMany
    {
        return $this->hasMany(DeliveryZone::class)->orderBy('priority');
    }

    /** @return HasMany<DiningArea, $this> */
    public function diningAreas(): HasMany
    {
        return $this->hasMany(DiningArea::class);
    }

    /** @return HasMany<DiningTable, $this> */
    public function diningTables(): HasMany
    {
        return $this->hasMany(DiningTable::class);
    }

    /** @return HasMany<Reservation, $this> */
    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    /** @return HasMany<Order, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /** @return HasMany<Membership, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    /** @return BelongsToMany<MenuItem, $this, TenantPivot> */
    public function menuItems(): BelongsToMany
    {
        return $this->belongsToMany(MenuItem::class, 'branch_menu_item')->using(TenantPivot::class)->withPivot(['is_available', 'price_minor']);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('branches')->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }
}
