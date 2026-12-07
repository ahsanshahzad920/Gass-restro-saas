<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PreferenceSource;
use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Something the assistant remembers about a signed-in customer, at one restaurant only.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $customer_id
 * @property string $key
 * @property mixed $value
 * @property PreferenceSource $source
 * @property string $confidence
 * @property string|null $evidence
 * @property CarbonImmutable|null $confirmed_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class CustomerPreference extends Model
{
    use BelongsToTenant;

    protected $fillable = ['customer_id', 'key', 'value', 'source', 'confidence', 'evidence', 'confirmed_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['value' => 'json', 'source' => PreferenceSource::class, 'confidence' => 'decimal:2', 'confirmed_at' => 'datetime'];
    }
}
