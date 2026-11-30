<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $user_id
 * @property string $event
 * @property list<string> $channels
 */
class NotificationPreference extends Model
{
    use BelongsToTenant;

    protected $fillable = ['user_id', 'event', 'channels'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['channels' => 'array'];
    }
}
