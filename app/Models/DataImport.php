<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $user_id
 * @property string $dataset
 * @property string $file_name
 * @property bool $dry_run
 * @property int $total_rows
 * @property int $valid_rows
 * @property int $imported_rows
 * @property array<int, list<string>> $problems
 * @property CarbonImmutable $created_at
 */
class DataImport extends Model
{
    use BelongsToTenant;

    protected $fillable = ['user_id', 'dataset', 'file_name', 'dry_run', 'total_rows', 'valid_rows', 'imported_rows', 'problems'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['dry_run' => 'boolean', 'problems' => 'array'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
