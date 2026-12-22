<?php

declare(strict_types=1);

namespace App\Models\Hr;

use App\Models\Branch;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Accrual, carryover and balance rules for a leave type (optionally per branch / employment type). */
class LeavePolicy extends Model
{
    use BelongsToTenant;

    protected $table = 'hr_leave_policies';

    protected $guarded = ['id', 'tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'max_balance_days' => 'decimal:2', 'days_per_period' => 'decimal:2', 'carryover_max_days' => 'decimal:2',
            'prorate_on_hire' => 'boolean', 'carryover_enabled' => 'boolean', 'allow_negative_balance' => 'boolean',
            'is_active' => 'boolean', 'effective_from' => 'date', 'effective_to' => 'date',
        ];
    }

    /** @return BelongsTo<LeaveType, $this> */
    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
