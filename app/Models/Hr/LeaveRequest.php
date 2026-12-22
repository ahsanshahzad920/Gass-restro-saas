<?php

declare(strict_types=1);

namespace App\Models\Hr;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An employee's request for leave; moves draft→submitted→approved|rejected|cancelled via the state machine. */
class LeaveRequest extends Model
{
    use BelongsToTenant;

    protected $table = 'hr_leave_requests';

    protected $guarded = ['id', 'tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'start_date' => 'date', 'end_date' => 'date', 'start_half' => 'boolean', 'end_half' => 'boolean',
            'hours' => 'decimal:2', 'effective_days' => 'decimal:2', 'decided_at' => 'datetime',
        ];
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
}
