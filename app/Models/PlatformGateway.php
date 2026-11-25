<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PaymentGateway;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property PaymentGateway $gateway
 * @property bool $is_enabled
 * @property bool $is_test_mode
 * @property array<string, mixed>|null $credentials
 * @property int $sort
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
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
