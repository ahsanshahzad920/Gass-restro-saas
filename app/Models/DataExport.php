<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasPublicUlid;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\URL;

/**
 * @property int $id
 * @property string $ulid
 * @property int $tenant_id
 * @property int $user_id
 * @property string $dataset
 * @property string $format
 * @property string $status
 * @property string|null $path
 * @property string|null $sha256
 * @property int $rows
 * @property string|null $error
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable|null $expires_at
 * @property CarbonImmutable $created_at
 */
class DataExport extends Model
{
    use BelongsToTenant, HasPublicUlid;

    public const string EVERYTHING = 'everything';

    protected $fillable = ['user_id', 'dataset', 'format', 'status'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['completed_at' => 'datetime', 'expires_at' => 'datetime', 'rows' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isDownloadable(): bool
    {
        return $this->status === 'done' && $this->path !== null && $this->expires_at?->isFuture() === true;
    }

    /** A short-lived link. Only the person who asked can use it, and only while they still work here. */
    public function downloadUrl(int $minutes = 30): string
    {
        $until = $this->expires_at !== null && $this->expires_at->lt(now()->addMinutes($minutes)) ? $this->expires_at : now()->addMinutes($minutes);

        return URL::temporarySignedRoute('exports.download', $until, ['export' => $this->ulid]);
    }
}
