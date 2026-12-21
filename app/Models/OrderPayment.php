<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PaymentGateway;
use App\Enums\PaymentStatus;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasPublicUlid;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $ulid
 * @property int $tenant_id
 * @property int $order_id
 * @property PaymentGateway $gateway
 * @property string|null $gateway_reference
 * @property string|null $method
 * @property PaymentStatus $status
 * @property string $currency_code
 * @property int $amount_minor
 * @property int|null $tendered_minor
 * @property string|null $failure_reason
 * @property array<array-key, mixed>|null $meta
 * @property CarbonImmutable|null $paid_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class OrderPayment extends Model
{
    use BelongsToTenant, HasPublicUlid;

    protected $fillable = [
        'order_id',
        'gateway',
        'gateway_reference',
        'idempotency_key',
        'method',
        'currency_code',
        'amount_minor',
        'tendered_minor',
        'failure_reason',
        'meta',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'gateway' => PaymentGateway::class,
            'status' => PaymentStatus::class,
            'meta' => 'array',
            'paid_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return HasMany<OrderRefund, $this> */
    public function refunds(): HasMany
    {
        return $this->hasMany(OrderRefund::class);
    }
}
