<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something points can buy: money off, a percentage off or a free dish.
 *
 * @property int $id
 * @property int $loyalty_program_id
 * @property string $name
 * @property string $type
 * @property int $value
 * @property int|null $menu_item_id
 * @property int $points_cost
 * @property int|null $min_tier_id
 * @property int|null $target_tier_id
 * @property int|null $validity_days
 * @property bool $is_active
 */
class LoyaltyReward extends Model
{
    use BelongsToTenant;

    protected $guarded = ['id', 'tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return BelongsTo<LoyaltyProgram, $this> */
    public function program(): BelongsTo
    {
        return $this->belongsTo(LoyaltyProgram::class, 'loyalty_program_id');
    }

    /** @return BelongsTo<MenuItem, $this> */
    public function menuItem(): BelongsTo
    {
        return $this->belongsTo(MenuItem::class);
    }

    /** @return BelongsTo<LoyaltyTier, $this> */
    public function targetTier(): BelongsTo
    {
        return $this->belongsTo(LoyaltyTier::class, 'target_tier_id');
    }

    /** @return BelongsTo<LoyaltyTier, $this> */
    public function minTier(): BelongsTo
    {
        return $this->belongsTo(LoyaltyTier::class, 'min_tier_id');
    }
}
