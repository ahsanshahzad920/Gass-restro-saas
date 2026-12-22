<?php

declare(strict_types=1);

namespace App\Models\Hr;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** A kind of leave (annual, sick…): its unit, whether it is paid, deducts balance, needs approval, etc. */
class LeaveType extends Model
{
    use BelongsToTenant;

    protected $table = 'hr_leave_types';

    protected $guarded = ['id', 'tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_paid' => 'boolean', 'deducts_balance' => 'boolean', 'affects_attendance' => 'boolean',
            'requires_approval' => 'boolean', 'requires_attachment' => 'boolean', 'is_active' => 'boolean',
        ];
    }
}
