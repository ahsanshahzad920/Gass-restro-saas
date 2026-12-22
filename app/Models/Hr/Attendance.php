<?php

declare(strict_types=1);

namespace App\Models\Hr;

use App\Models\Branch;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One computed attendance record per employee per work date, derived from clock events + shift + policy. */
class Attendance extends Model
{
    use BelongsToTenant;

    protected $table = 'hr_attendance';

    protected $guarded = ['id', 'tenant_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['work_date' => 'date', 'first_in' => 'datetime', 'last_out' => 'datetime', 'is_corrected' => 'boolean'];
    }

    /** Human labels for each status, for badges and selects. @return array<string, string> */
    public static function statusLabels(): array
    {
        return [
            'present' => __('Present'), 'late' => __('Late'), 'absent' => __('Absent'),
            'on_leave' => __('On leave'), 'holiday' => __('Holiday'), 'half_day' => __('Half day'),
        ];
    }

    /** The display label for a status value (falls back to a prettified slug). */
    public static function statusLabel(?string $status): string
    {
        return static::statusLabels()[$status] ?? \Illuminate\Support\Str::of((string) $status)->replace('_', ' ')->ucfirst()->toString();
    }

    /** Tailwind/Filament colour token for a status badge. */
    public static function statusColor(?string $status): string
    {
        return match ($status) {
            'present' => 'success', 'late', 'half_day' => 'warning', 'absent' => 'danger', default => 'gray',
        };
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** @return BelongsTo<Shift, $this> */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
