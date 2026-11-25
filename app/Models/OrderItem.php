<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Database\Factories\OrderItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $order_id
 * @property int|null $menu_item_id
 * @property int|null $menu_item_variation_id
 * @property string $name
 * @property string|null $variation_name
 * @property string|null $category_name
 * @property string|null $kitchen_station
 * @property int $quantity
 * @property int $unit_price_minor
 * @property int $addons_minor
 * @property int $discount_minor
 * @property string $tax_rate
 * @property int $tax_minor
 * @property int $total_minor
 * @property string|null $notes
 * @property CarbonImmutable|null $prepared_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class OrderItem extends Model
{
    /** @use HasFactory<OrderItemFactory> */
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'order_id',
        'menu_item_id',
        'menu_item_variation_id',
        'name',
        'variation_name',
        'category_name',
        'kitchen_station',
        'quantity',
        'unit_price_minor',
        'addons_minor',
        'discount_minor',
        'tax_rate',
        'tax_minor',
        'total_minor',
        'notes',
        'prepared_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'tax_rate' => 'decimal:4',
            'prepared_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<MenuItem, $this> */
    public function menuItem(): BelongsTo
    {
        return $this->belongsTo(MenuItem::class);
    }

    /** @return BelongsTo<MenuItemVariation, $this> */
    public function menuItemVariation(): BelongsTo
    {
        return $this->belongsTo(MenuItemVariation::class);
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return HasMany<OrderItemAddon, $this> */
    public function addons(): HasMany
    {
        return $this->hasMany(OrderItemAddon::class);
    }
}
