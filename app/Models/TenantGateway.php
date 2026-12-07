<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PaymentGateway;
use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property PaymentGateway $gateway
 * @property bool $is_enabled
 * @property bool $is_test_mode
 * @property string $status connected, invalid or not_set
 * @property string|null $account_name
 * @property string|null $webhook_error
 * @property CarbonImmutable|null $checked_at
 * @property array<string, mixed>|null $credentials
 * @property int $sort
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class TenantGateway extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'gateway',
        'is_enabled',
        'is_test_mode',
        'credentials',
        'sort',
    ];

    protected $hidden = ['credentials'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'gateway' => PaymentGateway::class,
            'is_enabled' => 'boolean',
            'is_test_mode' => 'boolean',
            'credentials' => 'encrypted:array',
            'checked_at' => 'datetime',
        ];
    }
}
