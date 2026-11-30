<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A walk-in party waiting for a table.
 *
 * @property int $id
 * @property int $branch_id
 * @property string $name
 * @property string|null $phone
 * @property int $party_size
 * @property int|null $quoted_minutes
 * @property string $status
 * @property int|null $dining_table_id
 * @property CarbonImmutable|null $notified_at
 * @property CarbonImmutable|null $seated_at
 * @property CarbonImmutable $created_at
 */
class WaitlistEntry extends Model
{
    use BelongsToTenant;

    protected $guarded = ['id', 'tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['notified_at' => 'datetime', 'seated_at' => 'datetime'];
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<DiningTable, $this> */
    public function diningTable(): BelongsTo
    {
        return $this->belongsTo(DiningTable::class);
    }
}
