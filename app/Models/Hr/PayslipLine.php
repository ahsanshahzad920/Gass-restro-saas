<?php

declare(strict_types=1);

namespace App\Models\Hr;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** A single line on a payslip: an earning, deduction or employer contribution. */
class PayslipLine extends Model
{
    use BelongsToTenant;

    protected $table = 'hr_payslip_lines';

    protected $guarded = ['id', 'tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['amount_minor' => 'integer'];
    }
}
