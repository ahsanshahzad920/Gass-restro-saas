<?php

declare(strict_types=1);

namespace App\Models\Hr;

use App\Models\Branch;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Rules for turning punches into attendance: rounding, grace, breaks, overtime and multipliers. */
class AttendancePolicy extends Model
{
    use BelongsToTenant;

    protected $table = 'hr_attendance_policies';

    protected $guarded = ['id', 'tenant_id'];

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'overtime_enabled' => 'boolean', 'overtime_requires_approval' => 'boolean', 'is_active' => 'boolean',
            'multiplier_normal' => 'decimal:2', 'multiplier_holiday' => 'decimal:2',
            'effective_from' => 'date', 'effective_to' => 'date',
        ];
    }
}
