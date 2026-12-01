<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A reward a customer redeemed with points, usable once until it expires.
 *
 * @property int $id
 * @property int $customer_id
 * @property int $loyalty_reward_id
 * @property int $points_spent
 * @property string $status
 * @property string|null $code
 * @property CarbonImmutable|null $valid_until
 * @property CarbonImmutable|null $used_at
 * @property int|null $order_id
 */
class LoyaltyGift extends Model
{
    use BelongsToTenant;

    protected $guarded = ['id', 'tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['valid_until' => 'datetime', 'used_at' => 'datetime'];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<LoyaltyReward, $this> */
    public function reward(): BelongsTo
    {
        return $this->belongsTo(LoyaltyReward::class, 'loyalty_reward_id');
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
