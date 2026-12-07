<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BillingInterval;
use App\Enums\PaymentGateway;
use App\Enums\SubscriptionStatus;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasPublicUlid;
use App\Support\Tenancy\ForgetsTenantPlan;
use Carbon\CarbonImmutable;
use Database\Factories\SubscriptionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $ulid
 * @property int $tenant_id
 * @property int $plan_id
 * @property int $plan_price_id
 * @property SubscriptionStatus $status
 * @property BillingInterval $interval
 * @property string $currency_code
 * @property int $amount_minor
 * @property PaymentGateway $gateway
 * @property string|null $gateway_customer_id
 * @property string|null $gateway_subscription_id
 * @property CarbonImmutable|null $trial_ends_at
 * @property CarbonImmutable|null $current_period_starts_at
 * @property CarbonImmutable|null $current_period_ends_at
 * @property bool $cancel_at_period_end
 * @property CarbonImmutable|null $canceled_at
 * @property CarbonImmutable|null $ended_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read int|null $live_guard
 * @property int|null $platform_coupon_id
 * @property int|null $pending_plan_price_id
 * @property CarbonImmutable|null $grace_ends_at
 * @property int $failed_attempts
 * @property string|null $cancel_reason
 * @property CarbonImmutable|null $trial_reminded_at
 */
class Subscription extends Model
{
    /** @use HasFactory<SubscriptionFactory> */
    use BelongsToTenant, ForgetsTenantPlan, HasFactory, HasPublicUlid;

    protected $fillable = [
        'plan_id',
        'plan_price_id',
        'interval',
        'currency_code',
        'gateway',
        'gateway_customer_id',
        'gateway_subscription_id',
        'trial_ends_at',
        'cancel_at_period_end',
        'platform_coupon_id',
        'pending_plan_price_id',
        'cancel_reason',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => SubscriptionStatus::class,
            'interval' => BillingInterval::class,
            'gateway' => PaymentGateway::class,
            'trial_ends_at' => 'datetime',
            'current_period_starts_at' => 'datetime',
            'current_period_ends_at' => 'datetime',
            'cancel_at_period_end' => 'boolean',
            'canceled_at' => 'datetime',
            'ended_at' => 'datetime',
            'grace_ends_at' => 'datetime',
            'trial_reminded_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Plan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /** @return BelongsTo<PlanPrice, $this> */
    public function planPrice(): BelongsTo
    {
        return $this->belongsTo(PlanPrice::class);
    }

    /** @return BelongsTo<PlanPrice, $this> */
    public function pendingPrice(): BelongsTo
    {
        return $this->belongsTo(PlanPrice::class, 'pending_plan_price_id');
    }

    /** @return BelongsTo<PlatformCoupon, $this> */
    public function coupon(): BelongsTo
    {
        return $this->belongsTo(PlatformCoupon::class, 'platform_coupon_id');
    }

    public function isLive(): bool
    {
        return in_array($this->status, [SubscriptionStatus::Trialing, SubscriptionStatus::Active, SubscriptionStatus::PastDue], true);
    }

    public function onTrial(): bool
    {
        return $this->status === SubscriptionStatus::Trialing && $this->trial_ends_at?->isFuture() === true;
    }

    /** @return HasMany<Invoice, $this> */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /** @return HasMany<SubscriptionPayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(SubscriptionPayment::class);
    }
}
