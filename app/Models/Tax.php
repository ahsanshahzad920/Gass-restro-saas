<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $name
 * @property string $rate
 * @property bool $is_inclusive
 * @property bool $is_default
 * @property array<array-key, mixed>|null $order_types
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
class Tax extends Model
{
    use BelongsToTenant, SoftDeletes;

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
}
