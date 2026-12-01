<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Every change to a gift card balance.
 *
 * @property int $id
 * @property int $gift_card_id
 * @property string $type
 * @property int $amount_minor
 * @property int $balance_after
 * @property int|null $order_id
 * @property string|null $note
 */
class GiftCardTransaction extends Model
{
    use BelongsToTenant;

    protected $guarded = ['id', 'tenant_id'];

    /** @return BelongsTo<GiftCard, $this> */
    public function giftCard(): BelongsTo
    {
        return $this->belongsTo(GiftCard::class);
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
