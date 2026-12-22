<?php

declare(strict_types=1);

namespace App\Models\Hr;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** A user's chosen, ordered set of HR dashboard widgets. */
class DashboardLayout extends Model
{
    use BelongsToTenant;

    protected $table = 'hr_dashboard_layouts';

    protected $guarded = ['id', 'tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['widgets' => 'array'];
    }
}
