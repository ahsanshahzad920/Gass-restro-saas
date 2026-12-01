<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasPublicUlid;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A delivery app connected to one branch.
 *
 * @property int $id
 * @property string $ulid
 * @property int $tenant_id
 * @property int $branch_id
 * @property string $provider
 * @property string $driver
 * @property bool $is_enabled
 * @property array<string, string|null>|null $config
 * @property CarbonImmutable|null $menu_synced_at
 * @property string|null $last_error
 */
class Integration extends Model
{
    use BelongsToTenant, HasPublicUlid;

    protected $guarded = ['id', 'tenant_id', 'ulid'];

    protected $hidden = ['config'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_enabled' => 'boolean', 'config' => 'encrypted:array', 'menu_synced_at' => 'datetime'];
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
