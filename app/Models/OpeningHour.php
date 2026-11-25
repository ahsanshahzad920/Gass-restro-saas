<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $branch_id
 * @property string $service
 * @property int $weekday
 * @property string $opens_at
 * @property string $closes_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class OpeningHour extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'branch_id',
        'service',
        'weekday',
        'opens_at',
        'closes_at',
    ];

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
