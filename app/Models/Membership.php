<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MembershipStatus;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Pivots\TenantPivot;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $user_id
 * @property int|null $branch_id
 * @property MembershipStatus $status
 * @property string|null $pos_pin Keyed hash, see PosPin
 * @property int $pos_pin_attempts
 * @property CarbonImmutable|null $pos_pin_locked_until
 * @property CarbonImmutable|null $last_active_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class Membership extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'branch_id',
        'last_active_at',
    ];

    protected $hidden = ['pos_pin'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => MembershipStatus::class,
            'pos_pin_attempts' => 'integer',
            'pos_pin_locked_until' => 'datetime',
            'last_active_at' => 'datetime',
        ];
    }

    /** @return BelongsToMany<Branch, $this, TenantPivot> */
    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class)->using(TenantPivot::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
