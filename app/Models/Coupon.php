<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CouponType;
use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $code
 * @property CouponType $type
 * @property string|null $percent
 * @property int|null $amount_minor
 * @property int|null $max_discount_minor
 * @property int $min_order_minor
 * @property array<array-key, mixed>|null $order_types
 * @property int|null $max_uses
 * @property int|null $max_uses_per_customer
 * @property int $used_count
 * @property CarbonImmutable|null $starts_at
 * @property CarbonImmutable|null $ends_at
 * @property bool $is_active
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 */
class Coupon extends Model
{
    use BelongsToTenant, SoftDeletes;

    protected $fillable = [
        'kind',
        'code',
        'name',
        'rules',
        'type',
        'percent',
        'amount_minor',
        'max_discount_minor',
        'min_order_minor',
        'order_types',
        'max_uses',
        'max_uses_per_customer',
        'starts_at',
        'ends_at',
        'is_active',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'type' => CouponType::class,
            'percent' => 'decimal:2',
            'order_types' => 'array',
            'rules' => 'array',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<CouponRedemption, $this> */
    public function redemptions(): HasMany
    {
        return $this->hasMany(CouponRedemption::class);
    }

    /** @return HasMany<VoucherCode, $this> */
    public function codes(): HasMany
    {
        return $this->hasMany(VoucherCode::class);
    }
}
