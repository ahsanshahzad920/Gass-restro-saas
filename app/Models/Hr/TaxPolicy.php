<?php

declare(strict_types=1);

namespace App\Models\Hr;

use App\Models\Branch;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Income-tax brackets (country-agnostic, configurable) applied to taxable pay. */
class TaxPolicy extends Model
{
    use BelongsToTenant;

    protected $table = 'hr_tax_policies';

    protected $guarded = ['id', 'tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['brackets' => 'array', 'effective_from' => 'date', 'effective_to' => 'date', 'is_active' => 'boolean'];
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
