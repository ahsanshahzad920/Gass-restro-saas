<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\UsageMetric;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property UsageMetric $metric
 * @property string $period
 * @property int $used
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class UsageCounter extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'metric',
        'period',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'metric' => UsageMetric::class,
        ];
    }
}
