<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Permission\Models\Permission;

/**
 * A per-person exception to their platform roles: "allow" grants an extra permission, "deny" blocks one
 * even if a role gives it. Optional expiry for temporary access (removed by permissions:expire-overrides).
 *
 * @property int $id
 * @property int $user_id
 * @property int $permission_id
 * @property string $effect
 * @property string|null $reason
 * @property int|null $set_by_id
 * @property CarbonImmutable|null $expires_at
 */
class PlatformPermissionOverride extends Model
{
    protected $table = 'platform_user_permission_overrides';

    protected $fillable = ['user_id', 'permission_id', 'effect', 'reason', 'set_by_id', 'expires_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }

    /** @return BelongsTo<Permission, $this> */
    public function permission(): BelongsTo
    {
        return $this->belongsTo(Permission::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
