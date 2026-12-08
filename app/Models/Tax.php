<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $name
 * @property string $rate
 * @property bool $is_inclusive
 * @property bool $is_default
 * @property array<array-key, mixed>|null $order_types
 * @property bool $is_active
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 */
class Tax extends Model
{
    use BelongsToTenant, LogsActivity, SoftDeletes;

    protected $fillable = [
        'name',
        'rate',
        'is_inclusive',
        'is_default',
        'order_types',
        'is_active',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'rate' => 'decimal:4',
            'is_inclusive' => 'boolean',
            'is_default' => 'boolean',
            'order_types' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('taxes')->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }

    /** Prices are shown before tax in the US and Canada; elsewhere (AU, NZ, UK, EU…) menu prices include it. */
    public static function inclusiveByDefault(?string $country): bool
    {
        return ! in_array(strtoupper((string) $country), ['US', 'CA'], true);
    }
}
