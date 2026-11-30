<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $branch_id
 * @property string $name
 * @property int $sort
 */
class Floor extends Model
{
    use BelongsToTenant, SoftDeletes;

    protected $fillable = ['branch_id', 'name', 'sort'];

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return HasMany<DiningArea, $this> */
    public function zones(): HasMany
    {
        return $this->hasMany(DiningArea::class);
    }
}
