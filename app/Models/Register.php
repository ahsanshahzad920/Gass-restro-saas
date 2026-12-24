<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A till. One open session at a time.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $branch_id
 * @property string $name
 * @property bool $is_active
 * @property int $paper_width
 */
class Register extends Model
{
    use BelongsToTenant, SoftDeletes;

    protected $fillable = ['branch_id', 'name', 'is_active', 'paper_width'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'paper_width' => 'integer'];
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return HasMany<PosSession, $this> */
    public function sessions(): HasMany
    {
        return $this->hasMany(PosSession::class);
    }

    public function openSession(): ?PosSession
    {
        return PosSession::query()->where('register_id', $this->id)->whereNull('closed_at')->latest('opened_at')->first();
    }
}
