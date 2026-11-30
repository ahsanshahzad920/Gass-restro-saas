<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $branch_id
 * @property int $primary_table_id
 * @property list<int> $table_ids
 * @property int|null $merged_by_id
 * @property CarbonImmutable $merged_at
 * @property CarbonImmutable|null $ended_at
 */
class TableMerge extends Model
{
    use BelongsToTenant;

    protected $fillable = ['branch_id', 'primary_table_id', 'table_ids', 'merged_by_id', 'merged_at', 'ended_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['table_ids' => 'array', 'merged_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    /** @return BelongsTo<DiningTable, $this> */
    public function primaryTable(): BelongsTo
    {
        return $this->belongsTo(DiningTable::class, 'primary_table_id');
    }

    /** @return BelongsTo<User, $this> */
    public function mergedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'merged_by_id');
    }
}
