<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A table held for a time range: a private event, repairs, or a booking.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $dining_table_id
 * @property int|null $reservation_id
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 * @property string|null $reason
 */
class TableBlock extends Model
{
    use BelongsToTenant;

    protected $fillable = ['dining_table_id', 'reservation_id', 'starts_at', 'ends_at', 'reason', 'created_by_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    /** @return BelongsTo<DiningTable, $this> */
    public function diningTable(): BelongsTo
    {
        return $this->belongsTo(DiningTable::class);
    }

    /** @return BelongsTo<Reservation, $this> */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    /**
     * Blocks overlapping a time range.
     *
     * @param  Builder<TableBlock>  $query
     * @return Builder<TableBlock>
     */
    public function scopeOverlapping(Builder $query, \DateTimeInterface $from, \DateTimeInterface $until): Builder
    {
        return $query->where('starts_at', '<', $until)->where('ends_at', '>', $from);
    }
}
