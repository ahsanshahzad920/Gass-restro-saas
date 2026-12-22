<?php

declare(strict_types=1);

namespace App\Models\Hr;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A raw clock punch (in/out) from the POS PIN pad, web self-service or mobile. Never edited. */
class ClockEvent extends Model
{
    use BelongsToTenant;

    protected $table = 'hr_clock_events';

    protected $guarded = ['id', 'tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['latitude' => 'float', 'longitude' => 'float', 'within_geofence' => 'boolean', 'happened_at' => 'datetime'];
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
