<?php

declare(strict_types=1);

namespace App\Support\Website;

use App\Models\Branch;
use App\Models\Menu;
use App\Models\MenuHour;
use App\Models\OpeningHour;
use App\Support\Branches\BusinessDay;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** "Open now · closes 10 pm" from the branch opening hours, in the branch's own time zone. */
final class Hours
{
    /**
     * Opening hours by ISO weekday: the branch's own hours, else the hours of its online menus
     * (Menus › Opening hours). Empty means no hours are set (or an online menu runs all day).
     *
     * @return Collection<int, Collection<int, object{weekday: int, opens_at: string, closes_at: string}>>
     */
    public static function week(Branch $branch): Collection
    {
        $rows = OpeningHour::query()->where('branch_id', $branch->id)->orderBy('weekday')->orderBy('opens_at')->get()
            ->map(fn (OpeningHour $h): object => (object) ['weekday' => (int) $h->weekday, 'opens_at' => (string) $h->opens_at, 'closes_at' => (string) $h->closes_at]);

        if ($rows->isEmpty()) {
            $menus = Menu::query()->with('hours')->where('is_active', true)->where('is_online', true)
                ->where(fn ($q) => $q->doesntHave('branches')->orWhereHas('branches', fn ($b) => $b->whereKey($branch->id)))->get();
            if ($menus->isEmpty() || $menus->contains(fn (Menu $m): bool => $m->hours->isEmpty())) {
                return collect();
            }
            $rows = $menus->flatMap(fn (Menu $m) => $m->hours)->flatMap(fn (MenuHour $h) => collect($h->weekdays)
                ->map(fn ($d): object => (object) ['weekday' => (int) $d, 'opens_at' => (string) $h->starts_at, 'closes_at' => (string) $h->ends_at]))
                ->unique(fn (object $s): string => $s->weekday.$s->opens_at.$s->closes_at)
                ->sortBy(fn (object $s): string => $s->weekday.' '.$s->opens_at)->values();
        }

        return $rows->groupBy('weekday')->toBase();
    }

    /** True while open now, or when no hours are set at all. */
    public static function openNow(?Branch $branch): bool
    {
        return $branch === null || self::week($branch)->isEmpty() || self::state($branch)['open'];
    }

    /** @return array{open: bool, label: string, today: int, week: Collection<array-key, mixed>} */
    public static function state(?Branch $branch): array
    {
        if ($branch === null) {
            return ['open' => false, 'label' => '', 'today' => 1, 'week' => collect()];
        }

        $now = CarbonImmutable::now(BusinessDay::timezone($branch));
        $week = self::week($branch);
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
