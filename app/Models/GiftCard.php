<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A stored-value card paid with like money. Its balance is liability until spent.
 *
 * @property int $id
 * @property int|null $gift_card_batch_id
 * @property int|null $customer_id
 * @property string $code
 * @property int $initial_minor
 * @property int $balance_minor
 * @property CarbonImmutable|null $expires_on
 * @property string $status
 */
class GiftCard extends Model
{
    use BelongsToTenant;

    protected $guarded = ['id', 'tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['expires_on' => 'date'];
    }

    /** @return BelongsTo<GiftCardBatch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(GiftCardBatch::class, 'gift_card_batch_id');
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return HasMany<GiftCardTransaction, $this> */
    public function transactions(): HasMany
    {
        return $this->hasMany(GiftCardTransaction::class);
    }
}
