<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SubscriptionStatus;
use App\Enums\TenantStatus;
use App\Models\Concerns\HasPublicUlid;
use App\Models\Scopes\TenantScope;
use App\Support\Money\CurrencyStyle;
use Carbon\CarbonImmutable;
use Database\Factories\TenantFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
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
 * @property bool $show_on_landing
 * @property bool $is_demo
 * @property bool $is_test
 * @property bool $require_staff_two_factor
 * @property string|null $rejection_reason
 * @property string|null $suspension_reason
 * @property CarbonImmutable|null $approved_at
 * @property CarbonImmutable|null $went_live_at
 * @property CarbonImmutable|null $submitted_at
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
            'country_code', 'cuisine', 'is_demo', 'is_test', 'show_on_landing', 'featured_sort', 'onboarding_step', 'require_staff_two_factor', 'onboarded_at',
            'went_live_at', 'submitted_at', 'approved_at', 'rejected_at', 'rejection_reason', 'suspended_at', 'suspension_reason',
            'created_at', 'updated_at', 'deleted_at',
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
            'show_on_landing' => 'boolean',
            'is_demo' => 'boolean',
            'is_test' => 'boolean',
            'require_staff_two_factor' => 'boolean',
            'onboarded_at' => 'datetime',
            'went_live_at' => 'datetime',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
            'suspended_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // A restaurant with a country starts in that country's currency, until it has orders.
        static::saving(function (self $tenant): void {
            if ($tenant->isDirty('country_code') && ! $tenant->isDirty('currency_code') && $tenant->country_code !== null
                && ! Order::withoutTenancy()->where('tenant_id', $tenant->id)->exists()) {
                $tenant->currency_code = CurrencyStyle::forCountry($tenant->country_code);
            }
        });
    }

    public function isLive(): bool
    {
        return $this->status === TenantStatus::Active;
    }

    /** The address every restaurant always has, whatever custom domain it adds. */
    public function subdomain(): string
    {
        return $this->slug.'.'.config('dinein.central_domain');
    }

    public function primaryHost(): string
    {
        return Domain::withoutTenancy()
            ->where('tenant_id', $this->id)
            ->where('is_primary', true)
            ->whereNotNull('verified_at')
            ->first()->domain ?? $this->subdomain();
    }

    /** Name plus subdomain, so restaurants with the same name can be told apart in lists, selects and search. */
    public function label(): string
    {
        return $this->name.' · '.$this->slug;
    }

    /** @return array<string, string> id => "Name · subdomain" for selects */
    public static function options(): array
    {
        $out = [];
        foreach (self::query()->orderBy('name')->get(['id', 'name', 'slug']) as $t) {
            if ($t instanceof self) {
                $out[(string) $t->getKey()] = $t->label();
            }
        }

        return $out;
    }

    public function url(string $path = '', ?string $host = null): string
    {
        $port = config('dinein.port');

        return config('dinein.scheme').'://'.($host ?? $this->primaryHost()).($port ? ':'.$port : '').'/'.ltrim($path, '/');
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

    /**
     * The live subscription (trialing, active or past due). At most one exists (subscriptions.live_guard).
     * Unscoped so the platform admin can list it outside any restaurant.
     *
     * @return HasOne<Subscription, $this>
     */
    public function liveSubscription(): HasOne
    {
        return $this->hasOne(Subscription::class)->withoutGlobalScope(TenantScope::class)
            ->whereIn('status', [SubscriptionStatus::Trialing, SubscriptionStatus::Active, SubscriptionStatus::PastDue]);
    }
}
