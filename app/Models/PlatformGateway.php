<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PaymentGateway;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property PaymentGateway $gateway
 * @property bool $is_enabled
 * @property bool $is_test_mode
 * @property array<string, mixed>|null $credentials
 * @property int $sort
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class PlatformGateway extends Model
{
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
        ];
    }
}
