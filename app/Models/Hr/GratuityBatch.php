<?php

declare(strict_types=1);

namespace App\Models\Hr;

use App\Models\Branch;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A period's collected POS tips, split into shares and moved collected→previewed→approved→distributed. */
class GratuityBatch extends Model
{
    use BelongsToTenant;

    protected $table = 'hr_gratuity_batches';

    protected $guarded = ['id', 'tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date', 'collected_minor' => 'integer'];
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<GratuityPolicy, $this> */
    public function policy(): BelongsTo
    {
        return $this->belongsTo(GratuityPolicy::class, 'gratuity_policy_id');
    }

    /** @return HasMany<GratuityShare, $this> */
    public function shares(): HasMany
    {
        return $this->hasMany(GratuityShare::class, 'gratuity_batch_id');
    }
}
