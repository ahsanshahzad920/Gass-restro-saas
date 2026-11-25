<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TenantStatus;
use App\Models\Concerns\HasPublicUlid;
use Database\Factories\TenantFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Stancl\Tenancy\Database\Models\Tenant as BaseTenant;

/**
 * A restaurant. Query its data inside $tenant->run(fn () => ...), which activates the tenant scope.
 *
 * @property int $id
 * @property string $ulid
 * @property string $name
 * @property string $slug
 * @property int $owner_id
 * @property int|null $template_id
 * @property TenantStatus $status
 * @property string $currency_code
 * @property string $locale
 * @property string $timezone
 * @property bool $is_featured
 */
class Tenant extends BaseTenant
{
    /** @use HasFactory<TenantFactory> */
    use HasFactory, HasPublicUlid, SoftDeletes;

    protected $guarded = ['*'];

    protected $fillable = ['name', 'slug', 'template_id', 'currency_code', 'locale', 'timezone', 'country_code', 'cuisine'];

    /** @return list<string> */
    public static function getCustomColumns(): array
    {
        return [
            'id', 'ulid', 'name', 'slug', 'owner_id', 'template_id', 'status', 'currency_code', 'locale', 'timezone',
            'country_code', 'cuisine', 'is_featured', 'featured_sort', 'onboarding_step', 'onboarded_at', 'went_live_at',
            'approved_at', 'suspended_at', 'suspension_reason', 'created_at', 'updated_at', 'deleted_at',
        ];
    }

    public function getIncrementing(): bool
    {
        return true;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => TenantStatus::class,
            'is_featured' => 'boolean',
            'onboarded_at' => 'datetime',
            'went_live_at' => 'datetime',
            'approved_at' => 'datetime',
            'suspended_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return BelongsTo<Template, $this> */
    public function template(): BelongsTo
    {
        return $this->belongsTo(Template::class);
    }

    /** @return BelongsTo<Currency, $this> */
    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency_code', 'code');
    }

    /** @return HasMany<Domain, $this> */
    public function domains(): HasMany
    {
        return $this->hasMany(Domain::class);
    }

    /** @return HasMany<Branch, $this> */
    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }

    /** @return HasMany<Membership, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    /** @return HasMany<Subscription, $this> */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }
}
