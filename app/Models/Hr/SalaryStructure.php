<?php

declare(strict_types=1);

namespace App\Models\Hr;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** A reusable set of pay components (with default amounts/rates) applied to employees. */
class SalaryStructure extends Model
{
    use BelongsToTenant;

    protected $table = 'hr_salary_structures';

    protected $guarded = ['id', 'tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['components' => 'array', 'is_active' => 'boolean'];
    }
}
