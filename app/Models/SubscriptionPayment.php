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

/**
 * @property int $id
 * @property string $ulid
 * @property int $tenant_id
 * @property int $subscription_id
 * @property int|null $invoice_id
 * @property PaymentGateway $gateway
 * @property string|null $gateway_reference
 * @property PaymentStatus $status
 * @property string $currency_code
 * @property int $amount_minor
 * @property string|null $failure_reason
 * @property string|null $offline_reference
 * @property int|null $reviewed_by_id
 * @property CarbonImmutable|null $reviewed_at
 * @property CarbonImmutable|null $paid_at
 * @property int $refunded_minor
 * @property CarbonImmutable|null $refunded_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class SubscriptionPayment extends Model
{
    use BelongsToTenant, HasPublicUlid;

    protected $fillable = [
        'subscription_id',
        'invoice_id',
        'gateway',
        'gateway_reference',
        'currency_code',
        'amount_minor',
        'failure_reason',
        'offline_reference',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'gateway' => PaymentGateway::class,
            'status' => PaymentStatus::class,
            'reviewed_at' => 'datetime',
            'paid_at' => 'datetime',
            'refunded_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_id');
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /** @return BelongsTo<Subscription, $this> */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }
}
