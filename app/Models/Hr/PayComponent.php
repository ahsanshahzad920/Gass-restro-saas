<?php

declare(strict_types=1);

namespace App\Models\Hr;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** A payslip line definition: an earning, deduction or employer contribution and how it is calculated. */
class PayComponent extends Model
{
    use BelongsToTenant;

    protected $table = 'hr_pay_components';

    protected $guarded = ['id', 'tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['amount_minor' => 'integer', 'rate' => 'decimal:3', 'affects_net' => 'boolean', 'is_active' => 'boolean'];
    }
}
