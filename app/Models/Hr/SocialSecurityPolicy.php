<?php

declare(strict_types=1);

namespace App\Models\Hr;

use App\Models\Branch;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Employee and employer social-security rates on a base, with an optional cap. */
class SocialSecurityPolicy extends Model
{
    use BelongsToTenant;

    protected $table = 'hr_social_security_policies';

    protected $guarded = ['id', 'tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['employee_rate' => 'decimal:3', 'employer_rate' => 'decimal:3', 'cap_minor' => 'integer', 'effective_from' => 'date', 'effective_to' => 'date', 'is_active' => 'boolean'];
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
