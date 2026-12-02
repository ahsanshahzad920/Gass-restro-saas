<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $to
 * @property string $subject
 * @property string|null $template
 * @property int|null $tenant_id
 * @property string $status
 * @property string|null $mailer
 * @property string|null $html
 * @property CarbonImmutable|null $created_at
 */
class SentEmail extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['to', 'subject', 'template', 'tenant_id', 'status', 'mailer', 'html'];

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
