<?php

declare(strict_types=1);

namespace App\Models\Hr;

use App\Models\Branch;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A working shift for a branch. Overnight when the end time is at or before the start time. */
class Shift extends Model
{
    use BelongsToTenant, SoftDeletes;

    protected $table = 'hr_shifts';

    protected $guarded = ['id', 'tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_overnight' => 'boolean', 'is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(function (Shift $shift): void {
            $shift->is_overnight = substr((string) $shift->end_time, 0, 5) <= substr((string) $shift->start_time, 0, 5);
        });
    }

    /** Scheduled minutes of work (span minus the unpaid break), handling overnight shifts. */
    public function minutes(): int
    {
        [$sh, $sm] = array_map(intval(...), explode(':', substr((string) $this->start_time, 0, 5)));
        [$eh, $em] = array_map(intval(...), explode(':', substr((string) $this->end_time, 0, 5)));
        $span = ($eh * 60 + $em) - ($sh * 60 + $sm);
        if ($span <= 0) {
            $span += 24 * 60;
        }

        return max(0, $span - (int) $this->break_minutes);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
