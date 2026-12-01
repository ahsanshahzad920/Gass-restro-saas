<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A whole-platform database backup made by spatie/laravel-backup. Platform level: not tenant scoped.
 *
 * @property int $id
 * @property string $disk
 * @property string $path
 * @property int $size
 * @property string $sha256
 * @property string $kind
 * @property CarbonImmutable|null $restored_at
 * @property int|null $restored_by_id
 * @property CarbonImmutable $created_at
 */
class PlatformBackup extends Model
{
    protected $fillable = ['disk', 'path', 'size', 'sha256', 'kind'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['restored_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function restoredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'restored_by_id');
    }
}
