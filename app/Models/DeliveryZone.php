<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DeliveryZoneType;
use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $branch_id
 * @property string $name
 * @property DeliveryZoneType $type
 * @property int|null $radius_meters
 * @property array<array-key, mixed>|null $polygon
 * @property string|null $min_latitude
 * @property string|null $max_latitude
 * @property string|null $min_longitude
 * @property string|null $max_longitude
 * @property int $fee_minor
 * @property int $min_order_minor
 * @property int|null $free_over_minor
 * @property int|null $eta_minutes
 * @property bool $is_active
 * @property int $priority
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 */
class DeliveryZone extends Model
{
    use BelongsToTenant, SoftDeletes;

    protected $fillable = [
        'branch_id',
        'name',
        'type',
        'radius_meters',
        'polygon',
        'min_latitude',
        'max_latitude',
        'min_longitude',
        'max_longitude',
        'fee_minor',
        'min_order_minor',
        'free_over_minor',
        'eta_minutes',
        'is_active',
        'priority',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'type' => DeliveryZoneType::class,
            'polygon' => 'array',
            'min_latitude' => 'decimal:7',
            'max_latitude' => 'decimal:7',
            'min_longitude' => 'decimal:7',
            'max_longitude' => 'decimal:7',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
