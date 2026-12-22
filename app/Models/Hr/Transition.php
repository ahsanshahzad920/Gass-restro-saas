<?php

declare(strict_types=1);

namespace App\Models\Hr;

use App\Models\Concerns\BelongsToTenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One row per state change of any HR state machine (leave, overtime, payroll run, payslip, gratuity):
 * who moved it, from which state to which, when and why.
 */
class Transition extends Model
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    protected $table = 'hr_transitions';

    protected $guarded = ['id', 'tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
