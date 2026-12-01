<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * How guests earn points.
 *
 * @property int $id
 * @property string $name
 * @property string $points_per_unit
 * @property int|null $expiry_days
 * @property bool $is_active
 */
class LoyaltyProgram extends Model
{
    use BelongsToTenant;

    protected $guarded = ['id', 'tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'points_per_unit' => 'decimal:2'];
    }

    /** @return HasMany<LoyaltyTier, $this> */
    public function tiers(): HasMany
    {
        return $this->hasMany(LoyaltyTier::class);
    }

    /** @return HasMany<LoyaltyReward, $this> */
    public function rewards(): HasMany
    {
        return $this->hasMany(LoyaltyReward::class);
    }

    /** @return HasMany<LoyaltyPromotion, $this> */
    public function promotions(): HasMany
    {
        return $this->hasMany(LoyaltyPromotion::class);
    }
}
