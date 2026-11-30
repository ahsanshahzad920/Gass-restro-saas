<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * How one restaurant sends one kind of message. Secrets live in the encrypted config.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $channel
 * @property string $driver
 * @property bool $is_enabled
 * @property array<string, string|null>|null $config
 * @property CarbonImmutable|null $tested_at
 */
class NotificationChannel extends Model
{
    use BelongsToTenant;

    protected $fillable = ['channel', 'driver', 'is_enabled', 'config'];

    protected $hidden = ['config'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_enabled' => 'boolean', 'config' => 'encrypted:array', 'tested_at' => 'datetime'];
    }
}
