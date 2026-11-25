<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\RefundStatus;
use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $order_payment_id
 * @property int|null $user_id
 * @property string|null $gateway_reference
 * @property RefundStatus $status
 * @property int $amount_minor
 * @property string|null $reason
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class OrderRefund extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'order_payment_id',
        'gateway_reference',
        'amount_minor',
        'reason',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => RefundStatus::class,
        ];
    }

    /** @return BelongsTo<OrderPayment, $this> */
    public function orderPayment(): BelongsTo
    {
        return $this->belongsTo(OrderPayment::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
