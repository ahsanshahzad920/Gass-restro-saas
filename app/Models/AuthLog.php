<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Platform-wide sign-in history. A restaurant sees only entries of people who work there.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string|null $email
 * @property string $event
 * @property string|null $ip
 * @property string|null $device
 * @property CarbonImmutable $created_at
 */
class AuthLog extends Model
{
    public const array EVENTS = ['login', 'failed', 'logout', 'two_factor_passed', 'two_factor_failed', 'lockout'];

    public $timestamps = false;

    protected $fillable = ['user_id', 'email', 'event', 'ip', 'device', 'created_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
