<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A platform message to restaurants: a banner in the back office, optionally also emailed to owners.
 *
 * @property int $id
 * @property string $title
 * @property string $body
 * @property string $tone
 * @property list<int|string>|null $plan_ids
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
    protected $fillable = ['title', 'body', 'tone', 'plan_ids', 'send_email', 'starts_at', 'ends_at', 'is_active'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'plan_ids' => 'array',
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

    public function reaches(?Plan $plan): bool
    {
        $plans = array_map('intval', $this->plan_ids ?? []);

        return $plans === [] || ($plan !== null && in_array($plan->id, $plans, true));
    }
}
