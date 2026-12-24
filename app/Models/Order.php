<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentGateway;
use App\Enums\PaymentStatus;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasPublicUlid;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $ulid
 * @property int $tenant_id
 * @property int $branch_id
 * @property int|null $customer_id
 * @property int|null $dining_table_id
 * @property int|null $delivery_zone_id
 * @property int|null $coupon_id
 * @property int|null $pos_session_id
 * @property int|null $created_by_id
 * @property int $number
 * @property string|null $idempotency_key
 * @property OrderType $type
 * @property OrderChannel $channel
 * @property OrderStatus $status
 * @property PaymentStatus $payment_status
 * @property PaymentGateway|null $payment_gateway
 * @property string $customer_name
 * @property string|null $customer_email
 * @property string|null $customer_phone
 * @property array<array-key, mixed>|null $delivery_address
 * @property string|null $delivery_latitude
 * @property string|null $delivery_longitude
 * @property string|null $payment_reference
 * @property string|null $delivery_provider_id
 * @property string|null $delivery_status
 * @property string|null $delivery_tracking_url
 * @property string|null $courier_name
 * @property string|null $delivery_error
 * @property string|null $table_name
 * @property string|null $coupon_code
 * @property string $currency_code
 * @property int $subtotal_minor
 * @property int $discount_minor
 * @property int $tax_minor
 * @property int $tax_included_minor
 * @property int $delivery_fee_minor
 * @property int $service_fee_minor
 * @property int $tip_minor
 * @property int $total_minor
 * @property int $refunded_minor
 * @property string|null $notes
 * @property string|null $cancel_reason
 * @property string $locale
 * @property CarbonImmutable|null $scheduled_for
 * @property CarbonImmutable|null $estimated_ready_at
 * @property CarbonImmutable|null $placed_at
 * @property CarbonImmutable|null $accepted_at
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable|null $cancelled_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use BelongsToTenant, HasFactory, HasPublicUlid;

    protected $fillable = [
        'branch_id',
        'customer_id',
        'dining_table_id',
        'delivery_zone_id',
        'coupon_id',
        'pos_session_id',
        'idempotency_key',
        'type',
        'channel',
        'payment_gateway',
        'customer_name',
        'customer_email',
        'customer_phone',
        'delivery_address',
        'delivery_latitude',
        'delivery_longitude',
        'table_name',
        'coupon_code',
        'tip_minor',
        'notes',
        'cancel_reason',
        'locale',
        'scheduled_for',
        'estimated_ready_at',
        'placed_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'type' => OrderType::class,
            'channel' => OrderChannel::class,
            'is_test' => 'boolean',
            'status' => OrderStatus::class,
            'payment_status' => PaymentStatus::class,
            'payment_gateway' => PaymentGateway::class,
            'delivery_address' => 'array',
            'delivery_latitude' => 'decimal:7',
            'delivery_longitude' => 'decimal:7',
            'scheduled_for' => 'datetime',
            'estimated_ready_at' => 'datetime',
            'placed_at' => 'datetime',
            'accepted_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<Coupon, $this> */
    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<DeliveryZone, $this> */
    public function deliveryZone(): BelongsTo
    {
        return $this->belongsTo(DeliveryZone::class);
    }

    /** @return BelongsTo<DiningTable, $this> */
    public function diningTable(): BelongsTo
    {
        return $this->belongsTo(DiningTable::class);
    }

    /** @return BelongsTo<PosSession, $this> */
    public function posSession(): BelongsTo
    {
        return $this->belongsTo(PosSession::class);
    }

    /** @return HasMany<OrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /** @return HasMany<OrderTax, $this> */
    public function taxes(): HasMany
    {
        return $this->hasMany(OrderTax::class);
    }

    /** @return HasMany<OrderStatusHistory, $this> */
    public function statusHistory(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->oldest();
    }

    /** @return HasMany<OrderPayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(OrderPayment::class);
    }

    /**
     * Single source of truth for an order's money position, in integer minor units. Everything that shows
     * a payment badge or balance (POS order list + panel, Tables, /orders, KDS, receipt) must use these,
     * never its own sum. Uses the loaded `payments` relation when present to avoid N+1 in lists.
     */
    public function capturedMinor(): int
    {
        $paid = \App\Enums\PaymentStatus::Paid;

        return (int) ($this->relationLoaded('payments')
            ? $this->payments->where('status', $paid)->sum('amount_minor')
            : $this->payments()->where('status', $paid)->sum('amount_minor'));
    }

    /** Amount still to collect = total − captured payments (never negative). */
    public function balanceDue(): int
    {
        return max(0, (int) $this->total_minor - $this->capturedMinor());
    }

    /** unpaid | part_paid | paid | part_refunded | refunded — derived, not the stored column. */
    public function paymentState(): string
    {
        $captured = $this->capturedMinor();
        $refunded = (int) $this->refunded_minor;
        $total = (int) $this->total_minor;

        return match (true) {
            $refunded > 0 && $refunded >= $captured && $captured > 0 => 'refunded',
            $refunded > 0 => 'part_refunded',
            $captured <= 0 => $total > 0 ? 'unpaid' : 'paid',
            $captured < $total => 'part_paid',
            default => 'paid',
        };
    }

    /** Human label for the payment state (e.g. "$12.50 due" for a part payment). */
    public function paymentStateLabel(): string
    {
        $fmt = fn (int $m): string => \App\Filament\Restaurant\Concerns\Money::format($m);

        return match ($this->paymentState()) {
            'unpaid' => $this->balanceDue() > 0 ? __('Unpaid · :amount', ['amount' => $fmt($this->balanceDue())]) : __('Unpaid'),
            'part_paid' => __('Part-paid · :amount due', ['amount' => $fmt($this->balanceDue())]),
            'part_refunded' => __('Part-refunded'),
            'refunded' => __('Refunded'),
            default => __('Paid'),
        };
    }

    /** Badge colour token for the payment state. */
    public function paymentStateColor(): string
    {
        return match ($this->paymentState()) {
            'unpaid' => 'danger',
            'part_paid' => 'warning',
            'paid' => 'success',
            default => 'gray', // refunded / part_refunded
        };
    }

    /** @return HasMany<Review, $this> */
    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function total(): Money
    {
        return new Money($this->total_minor, $this->currency_code);
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function onBoard(Builder $query): void
    {
        $query->whereIn('status', OrderStatus::board());
    }
}
