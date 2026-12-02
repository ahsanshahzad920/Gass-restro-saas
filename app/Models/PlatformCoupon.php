<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A discount on a restaurant's subscription (not on food orders: those are tenant "coupons").
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string $type
 * @property string|null $percent
 * @property int|null $amount_minor
 * @property string|null $currency_code
 * @property string $duration
 * @property int|null $duration_months
 * @property list<int|string>|null $plan_ids
 * @property int|null $max_redemptions
 * @property int $redeemed_count
 * @property CarbonImmutable|null $starts_at
 * @property CarbonImmutable|null $ends_at
 * @property bool $is_active
 * @property array<string, string>|null $gateway_ids
 * @property CarbonImmutable|null $created_at
 */
class PlatformCoupon extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'code', 'name', 'type', 'percent', 'amount_minor', 'currency_code', 'duration', 'duration_months',
        'plan_ids', 'max_redemptions', 'starts_at', 'ends_at', 'is_active',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'percent' => 'decimal:2',
            'plan_ids' => 'array',
            'gateway_ids' => 'array',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $coupon): void {
            $coupon->code = strtoupper(trim($coupon->code));
        });
    }

    public static function findUsable(?string $code, PlanPrice $price): ?self
    {
        if ($code === null || trim($code) === '') {
            return null;
        }

        $coupon = self::query()->where('code', strtoupper(trim($code)))->first();

        return $coupon !== null && $coupon->usableFor($price) ? $coupon : null;
    }

    public function usableFor(PlanPrice $price): bool
    {
        $plans = array_map('intval', $this->plan_ids ?? []);

        return $this->is_active
            && ($this->starts_at === null || $this->starts_at->isPast())
            && ($this->ends_at === null || $this->ends_at->isFuture())
            && ($this->max_redemptions === null || $this->redeemed_count < $this->max_redemptions)
            && ($plans === [] || in_array($price->plan_id, $plans, true))
            && ($this->type === 'percent' || $this->currency_code === $price->currency_code);
    }

    /** The discount on one charge of this price. */
    public function discountOn(PlanPrice $price): Money
    {
        $minor = $this->type === 'percent'
            ? (int) round($price->amount_minor * (float) $this->percent / 100)
            : min($price->amount_minor, (int) $this->amount_minor);

        return new Money($minor, $price->currency_code);
    }

    public function label(): string
    {
        $off = $this->type === 'percent'
            ? rtrim(rtrim((string) $this->percent, '0'), '.').'%'
            : (new Money((int) $this->amount_minor, (string) $this->currency_code))->format();

        return match ($this->duration) {
            'forever' => __(':off off every payment', ['off' => $off]),
            'repeating' => __(':off off for :n months', ['off' => $off, 'n' => $this->duration_months]),
            default => __(':off off the first payment', ['off' => $off]),
        };
    }
}
