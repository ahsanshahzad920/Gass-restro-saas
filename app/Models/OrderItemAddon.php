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
 * @property int $order_item_id
 * @property int|null $addon_id
 * @property string $group_name
 * @property string $name
 * @property int $quantity
 * @property int $price_minor
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class OrderItemAddon extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'order_item_id',
        'addon_id',
        'group_name',
        'name',
        'quantity',
        'price_minor',
    ];

    /** @return BelongsTo<Addon, $this> */
    public function addon(): BelongsTo
    {
        return $this->belongsTo(Addon::class);
    }

    /** @return BelongsTo<OrderItem, $this> */
    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }
}
