<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PaymentGateway;
use App\Enums\WebhookStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int|null $tenant_id
 * @property string $scope
 * @property PaymentGateway $gateway
 * @property string $event_id
 * @property string $event_type
 * @property WebhookStatus $status
 * @property array<array-key, mixed> $payload
 * @property string|null $error
 * @property int $attempts
 * @property int|null $processing_ms
 * @property CarbonImmutable|null $processed_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class WebhookEvent extends Model
{
    protected $fillable = [
        'scope',
        'gateway',
        'event_id',
        'event_type',
        'payload',
        'error',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'gateway' => PaymentGateway::class,
            'status' => WebhookStatus::class,
            'payload' => 'array',
            'processed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
