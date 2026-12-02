<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A platform message to restaurants: a banner in the back office, optionally also emailed to owners.
 *
 * @property int $id
 * @property string $title
 * @property string $body
 * @property string $tone
 * @property list<int|string>|null $plan_ids
 * @property list<string>|null $statuses
 * @property list<string>|null $countries
 * @property bool $send_email
 * @property CarbonImmutable|null $emailed_at
 * @property CarbonImmutable|null $starts_at
 * @property CarbonImmutable|null $ends_at
 * @property bool $is_active
 * @property int|null $created_by_id
 * @property CarbonImmutable|null $created_at
 */
class Announcement extends Model
{
    protected $fillable = ['title', 'body', 'tone', 'plan_ids', 'statuses', 'countries', 'send_email', 'starts_at', 'ends_at', 'is_active'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'plan_ids' => 'array',
            'statuses' => 'array',
            'countries' => 'array',
            'send_email' => 'boolean',
            'emailed_at' => 'datetime',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $a): void {
            $a->created_by_id ??= auth()->id();
        });
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeShowing(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->where(fn (Builder $q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn (Builder $q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()));
    }

    /** Whether a restaurant (on this plan) is in the audience: plan, restaurant status and country, each empty = all. */
    public function reaches(?Plan $plan, ?Tenant $tenant = null): bool
    {
        $plans = array_map('intval', $this->plan_ids ?? []);
        $okPlan = $plans === [] || ($plan !== null && in_array($plan->id, $plans, true));
        $okStatus = ($this->statuses ?? []) === [] || ($tenant !== null && in_array($tenant->status->value, $this->statuses, true));
        $okCountry = ($this->countries ?? []) === [] || ($tenant !== null && in_array((string) $tenant->country_code, $this->countries, true));

        return $okPlan && $okStatus && $okCountry;
    }

    /** @return HasMany<AnnouncementRead, $this> */
    public function reads(): HasMany
    {
        return $this->hasMany(AnnouncementRead::class);
    }
}
