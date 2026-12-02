<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasPublicUlid;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A visitor working through /signup. Kept so an abandoned checkout gets one reminder and is cleaned later.
 *
 * @property int $id
 * @property string $ulid
 * @property string $email
 * @property string|null $name
 * @property string|null $restaurant
 * @property string|null $slug
 * @property int|null $plan_price_id
 * @property string|null $gateway
 * @property string $status
 * @property int|null $tenant_id
 * @property string|null $ip
 * @property CarbonImmutable|null $reminded_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class Signup extends Model
{
    use HasPublicUlid;

    protected $fillable = ['email', 'name', 'restaurant', 'slug', 'plan_price_id', 'gateway', 'status', 'tenant_id', 'ip'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['reminded_at' => 'datetime'];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsTo<PlanPrice, $this> */
    public function planPrice(): BelongsTo
    {
        return $this->belongsTo(PlanPrice::class);
    }
}
