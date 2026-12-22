<?php

declare(strict_types=1);

namespace App\Models\Hr;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One signed change to a leave balance: accrual, taken, adjustment, carryover or expiry. */
class BalanceTransaction extends Model
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    protected $table = 'hr_balance_transactions';

    protected $guarded = ['id', 'tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['days' => 'decimal:2', 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<LeaveBalance, $this> */
    public function balance(): BelongsTo
    {
        return $this->belongsTo(LeaveBalance::class, 'leave_balance_id');
    }
}
