<?php

declare(strict_types=1);

namespace App\Models\Hr;

use App\Models\Branch;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** When a leave request auto-approves, whether an attachment is required, and the approver chain. */
class LeaveApprovalRule extends Model
{
    use BelongsToTenant;

    protected $table = 'hr_leave_approval_rules';

    protected $guarded = ['id', 'tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['auto_approve_up_to_days' => 'decimal:2', 'requires_attachment' => 'boolean', 'approver_chain' => 'array', 'is_active' => 'boolean'];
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
