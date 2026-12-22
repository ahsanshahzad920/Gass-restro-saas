<?php

declare(strict_types=1);

namespace App\Models\Hr;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An employee's leave balance for a type and year; balance_days is the cached sum of its transactions. */
class LeaveBalance extends Model
{
    use BelongsToTenant;

    protected $table = 'hr_leave_balances';

    protected $guarded = ['id', 'tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['balance_days' => 'decimal:2'];
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** @return BelongsTo<LeaveType, $this> */
    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class);
    }

    /** @return HasMany<BalanceTransaction, $this> */
    public function transactions(): HasMany
    {
        return $this->hasMany(BalanceTransaction::class);
    }
}
