<?php

declare(strict_types=1);

namespace App\Support\Website;

use App\Models\TenantSite;
use App\Support\Branches\BusinessDay;
use Carbon\CarbonImmutable;

/**
 * Repeatable rows inside a home page section: weekly events, specials with a day and time window,
 * drinks on tap, upcoming games. They live in the section's own `items` array in
 * tenant_sites.sections, so every theme reads the same content and nothing new is stored per theme.
 *
 * One generic row covers all four lists; a section uses the fields it needs:
 *   title, text  translated texts            every list
 *   days         ISO weekdays 1-7, [] = any  events, specials
 *   start, end   'H:i' window, '' = all day  events, specials
 *   date         'Y-m-d'                     upcoming games
 *   meta         free text (style, ABV, TV)  drinks, games
 *   price        free text, shown as a chip  specials, drinks
 *   icon         lucide icon name            events
 *   item_id      a menu item or category     specials
 *   link         absolute or site-root URL   every list
 */
final class SectionItems
{
    /** The most rows one section keeps. */
    public const int MAX = 24;

    /** Icons a row can wear. Every one is in the project's Lucide subset (resources/svg/lucide). */
    public const array ICONS = ['music', 'megaphone', 'volume-2', 'monitor', 'award', 'ticket', 'utensils', 'calendar', 'flame', 'star', 'users', 'gift'];

    /**
     * Clean rows coming from the back office: trimmed texts, real weekdays, 'H:i' times only.
     *
     * @return list<array<string, mixed>>
     */
    public static function clean(mixed $rows): array
    {
        $texts = fn (mixed $v, int $n): array => array_filter(array_map(fn ($t): string => mb_substr(trim((string) $t), 0, $n), (array) $v), fn (string $t): bool => $t !== '');
        $time = fn (mixed $v): string => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v = trim((string) $v)) === 1 ? $v : '';
        $out = [];

        foreach (array_slice(array_filter((array) $rows, is_array(...)), 0, self::MAX) as $row) {
            $title = $texts($row['title'] ?? [], 80);
            $meta = mb_substr(trim((string) ($row['meta'] ?? '')), 0, 80);
            if ($title === [] && $meta === '') {
                continue;
            }
            $out[] = [
                'title' => $title,
                'text' => $texts($row['text'] ?? [], 240),
                'days' => array_values(array_unique(array_filter(array_map('intval', (array) ($row['days'] ?? [])), fn (int $d): bool => $d >= 1 && $d <= 7))),
                'start' => $time($row['start'] ?? ''),
                'end' => $time($row['end'] ?? ''),
                'date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d = trim((string) ($row['date'] ?? ''))) === 1 ? $d : '',
                'meta' => $meta,
                'price' => mb_substr(trim((string) ($row['price'] ?? '')), 0, 40),
                'icon' => in_array($row['icon'] ?? '', self::ICONS, true) ? (string) $row['icon'] : '',
                'item_id' => ($id = (int) ($row['item_id'] ?? 0)) > 0 ? $id : null,
                'link' => preg_match('#^(https?://|/|\#)#i', $l = trim((string) ($row['link'] ?? ''))) === 1 ? mb_substr($l, 0, 300) : '',
            ];
        }

        return $out;
    }

    /**
     * A section's rows, ready to render: texts already picked for the current language, plus
     * `now` (inside its day and time window) and `today` (runs today at all).
     *
     * @return list<array{title: string, text: string, days: list<int>, start: string, end: string, date: string, meta: string, price: string, icon: string, item_id: int|null, link: string, now: bool, today: bool, when: string}>
     */
    public static function for(string $section, ?TenantSite $site = null): array
    {
        $website = app(Website::class);
        $rows = self::clean($website->sectionRow($section, $site)['items'] ?? []);
        $clock = self::now();

        return array_map(fn (array $row): array => [
            ...$row,
            'title' => (string) Website::pick($row['title']),
            'text' => (string) Website::pick($row['text']),
            'now' => self::isNow($row, $clock),
            'today' => self::isToday($row, $clock),
            'when' => self::when($row),
        ], $rows);
    }

    /** Local time at the restaurant's default branch: specials turn on there, not on the server. */
    public static function now(): CarbonImmutable
    {
        $branch = app(Catalog::class)->branch();

        return CarbonImmutable::now($branch !== null ? BusinessDay::timezone($branch) : (string) (tenant()->timezone ?? 'UTC'));
    }

    /**
     * True while the current local time is inside the row's day and time window. An empty window
     * means all day; an end before the start runs past midnight (12pm–2am).
     *
     * @param  array<string, mixed>  $row
     */
    public static function isNow(array $row, ?CarbonImmutable $at = null): bool
    {
        $at ??= self::now();
        $start = (string) $row['start'];
        $end = (string) $row['end'];
        $clock = $at->format('H:i');
        $days = (array) $row['days'];

        if ($start === '' || $end === '' || $start === $end) {
            return self::onDay($days, $at->isoWeekday());
        }

        if ($end > $start) {
            return self::onDay($days, $at->isoWeekday()) && $clock >= $start && $clock < $end;
        }

        // Past midnight: tonight after the start, or the small hours of a window that began yesterday.
        return (self::onDay($days, $at->isoWeekday()) && $clock >= $start)
            || (self::onDay($days, $at->subDay()->isoWeekday()) && $clock < $end);
    }

    /** @param array<string, mixed> $row */
    public static function isToday(array $row, ?CarbonImmutable $at = null): bool
    {
        $at ??= self::now();

        if ($row['date'] !== '') {
            return (string) $row['date'] === $at->format('Y-m-d');
        }

        // No schedule at all (no date, no days): never badge it as "tonight".
        if ((array) $row['days'] === []) {
            return false;
        }

        return self::onDay((array) $row['days'], $at->isoWeekday());
    }

    /**
     * "Tue–Sat · 9pm–2am" for the card, from the days and the window. Empty when the row says nothing.
     *
     * @param  array<string, mixed>  $row
     */
    public static function when(array $row): string
    {
        $parts = array_filter([self::days((array) $row['days']), self::window((string) $row['start'], (string) $row['end'])]);

        return implode(' · ', $parts);
    }

    /**
     * "Tue–Sat", "Mon, Wed", "Daily".
     *
     * @param  array<array-key, mixed>  $days
     */
    public static function days(array $days): string
    {
        $days = array_values(array_unique(array_map('intval', $days)));
        sort($days);
        if ($days === [] || count($days) === 7) {
            return (string) __('Daily');
        }

        $names = [1 => __('Mon'), 2 => __('Tue'), 3 => __('Wed'), 4 => __('Thu'), 5 => __('Fri'), 6 => __('Sat'), 7 => __('Sun')];
        $runs = [];
        foreach ($days as $day) {
            $last = array_key_last($runs);
            if ($last !== null && $runs[$last][1] === $day - 1) {
                $runs[$last][1] = $day;
            } else {
                $runs[] = [$day, $day];
            }
        }

        return implode(', ', array_map(
            fn (array $run): string => $run[0] === $run[1]
                ? (string) $names[$run[0]]
                : ($run[1] - $run[0] === 1 ? $names[$run[0]].', '.$names[$run[1]] : $names[$run[0]].'–'.$names[$run[1]]),
            $runs,
        ));
    }

    /** "12pm–3pm" in the site language. */
    public static function window(string $start, string $end): string
    {
        if ($start === '' || $end === '' || $start === $end) {
            return '';
        }

        return self::clock($start).'–'.self::clock($end);
    }

    public static function clock(string $time): string
    {
        $at = CarbonImmutable::createFromFormat('H:i', $time);
        if ($at === null) {
            return $time;
        }

        return app()->getLocale() === 'en'
            ? mb_strtolower($at->format($at->minute === 0 ? 'ga' : 'g:ia'))
            : $at->format('H:i');
    }

    /** @param array<array-key, mixed> $days */
    private static function onDay(array $days, int $weekday): bool
    {
        return $days === [] || in_array($weekday, array_map('intval', $days), true);
    }
}
