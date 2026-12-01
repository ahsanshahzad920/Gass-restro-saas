<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Gift cards issued together, such as a corporate order.
 *
 * @property int $id
 * @property string $name
 * @property string|null $prefix
 * @property int $quantity
 * @property int $value_minor
 * @property CarbonImmutable|null $expires_on
 */
class GiftCardBatch extends Model
{
    use BelongsToTenant;

    protected $guarded = ['id', 'tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['expires_on' => 'date'];
    }

    /** @return HasMany<GiftCard, $this> */
    public function cards(): HasMany
    {
        return $this->hasMany(GiftCard::class);
    }
}
