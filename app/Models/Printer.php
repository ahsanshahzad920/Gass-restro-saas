<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A receipt or kitchen printer.
 *
 * @property int $id
 * @property int $branch_id
 * @property int|null $print_agent_id
 * @property string $name
 * @property string $type
 * @property string $connection
 * @property string|null $host
 * @property int $port
 * @property int $paper_mm
 * @property list<int>|null $category_ids
 * @property bool $is_active
 */
class Printer extends Model
{
    use BelongsToTenant;

    protected $guarded = ['id', 'tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['category_ids' => 'array', 'is_active' => 'boolean'];
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<PrintAgent, $this> */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(PrintAgent::class, 'print_agent_id');
    }

    /** @return HasMany<PrintJob, $this> */
    public function jobs(): HasMany
    {
        return $this->hasMany(PrintJob::class);
    }
}
