<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BillingInterval;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Database\Factories\PlanPriceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $plan_id
 * @property BillingInterval $interval
 * @property string $currency_code
 * @property int $amount_minor
 * @property array<array-key, mixed>|null $gateway_ids
 * @property bool $is_active
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class PlanPrice extends Model
{
    /** @use HasFactory<PlanPriceFactory> */
    use HasFactory;

    protected $fillable = [
        'plan_id',
        'interval',
        'currency_code',
        'amount_minor',
        'gateway_ids',
        'is_active',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'interval' => BillingInterval::class,
            'gateway_ids' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Currency, $this> */
    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency_code', 'code');
    }

    /** @return BelongsTo<Plan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function amount(): Money
    {
        return new Money($this->amount_minor, $this->currency_code);
    }
}
