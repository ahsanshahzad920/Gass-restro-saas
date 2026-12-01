<?php

declare(strict_types=1);

namespace App\Support\Website;

use App\Models\Branch;
use App\Models\OpeningHour;
use App\Support\Branches\BusinessDay;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** "Open now · closes 10 pm" from the branch opening hours, in the branch's own time zone. */
final class Hours
{
    /** @return array{open: bool, label: string, today: int, week: Collection<array-key, mixed>} */
    public static function state(?Branch $branch): array
    {
        if ($branch === null) {
            return ['open' => false, 'label' => '', 'today' => 1, 'week' => collect()];
        }

        $now = CarbonImmutable::now(BusinessDay::timezone($branch));
        $week = OpeningHour::query()->where('branch_id', $branch->id)->orderBy('weekday')->orderBy('opens_at')->get()->groupBy('weekday')->toBase();
        $fmt = fn (string $time): string => CarbonImmutable::createFromFormat('H:i', substr($time, 0, 5))?->format(app()->getLocale() === 'en' ? 'g:i a' : 'H:i') ?? $time;
        $clock = $now->format('H:i');

        // Today's slots, plus last night's slot that runs past midnight.
        foreach ($week->get($now->isoWeekday(), collect()) as $slot) {
            $opens = substr($slot->opens_at, 0, 5);
            $closes = substr($slot->closes_at, 0, 5);
            if ($clock >= $opens && ($closes <= $opens || $clock < $closes)) {
                return ['open' => true, 'label' => (string) __('Open now · closes :time', ['time' => $fmt($closes)]), 'today' => $now->isoWeekday(), 'week' => $week];
            }
        }
        foreach ($week->get($now->subDay()->isoWeekday(), collect()) as $slot) {
            if (substr($slot->closes_at, 0, 5) <= substr($slot->opens_at, 0, 5) && $clock < substr($slot->closes_at, 0, 5)) {
                return ['open' => true, 'label' => (string) __('Open now · closes :time', ['time' => $fmt($slot->closes_at)]), 'today' => $now->isoWeekday(), 'week' => $week];
            }
        }

        // Next opening within a week.
        for ($d = 0; $d < 7; $d++) {
            $day = $now->addDays($d);
            foreach ($week->get($day->isoWeekday(), collect()) as $slot) {
                if ($d > 0 || substr($slot->opens_at, 0, 5) > $clock) {
                    $label = (string) ($d === 0 ? __('Closed · opens :time', ['time' => $fmt($slot->opens_at)])
                        : ($d === 1 ? __('Closed · opens tomorrow :time', ['time' => $fmt($slot->opens_at)]) : __('Closed · opens :day', ['day' => $day->isoFormat('dddd')])));

                    return ['open' => false, 'label' => $label, 'today' => $now->isoWeekday(), 'week' => $week];
                }
            }
        }

        return ['open' => false, 'label' => $week->isEmpty() ? '' : (string) __('Closed'), 'today' => $now->isoWeekday(), 'week' => $week];
    }
}
