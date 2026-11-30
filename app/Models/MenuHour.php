<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $menu_id
 * @property list<int> $weekdays
 * @property string $starts_at
 * @property string $ends_at
 */
class MenuHour extends Model
{
    use BelongsToTenant;

    protected $fillable = ['weekdays', 'starts_at', 'ends_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['weekdays' => 'array'];
    }

    /** True when the local time falls inside these hours. Hours ending before they start run past midnight. */
    public function covers(CarbonInterface $local): bool
    {
        $days = array_map(intval(...), $this->weekdays);
        $time = $local->format('H:i:s');
        $start = strlen($this->starts_at) === 5 ? $this->starts_at.':00' : $this->starts_at;
        $end = strlen($this->ends_at) === 5 ? $this->ends_at.':00' : $this->ends_at;

        if ($start <= $end) {
            return in_array($local->isoWeekday(), $days, true) && $time >= $start && $time < $end;
        }

        // Past midnight: late on the listed day, or early the next day.
        return (in_array($local->isoWeekday(), $days, true) && $time >= $start)
            || (in_array($local->copy()->subDay()->isoWeekday(), $days, true) && $time < $end);
    }
}
