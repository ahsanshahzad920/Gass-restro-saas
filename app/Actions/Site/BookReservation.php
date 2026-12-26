<?php

declare(strict_types=1);

namespace App\Actions\Site;

use App\Enums\ReservationStatus;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\DiningTable;
use App\Models\OpeningHour;
use App\Models\Reservation;
use App\Support\Branches\BusinessDay;
use App\Support\Settings\TenantSettings;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * A table request from the public website, checked against the branch's reservation settings:
 * on or off, notice, largest party, time slots and booking hours. It starts as pending.
 */
final readonly class BookReservation
{
    public function __construct(private TenantSettings $settings) {}

    /** @param array{date: string, time: string, party_size: int|string, name: string, phone: string, email?: string|null, notes?: string|null} $data */
    public function handle(Branch $branch, array $data, ?Customer $customer = null): Reservation
    {
        $rule = fn (string $key): mixed => $this->settings->get('reservations.'.$key, $branch);

        if (! (bool) $rule('enabled')) {
            throw ValidationException::withMessages(['date' => __('This branch does not take online reservations.')]);
        }

        $party = (int) $data['party_size'];
        if ($party > (int) $rule('max_party')) {
            throw ValidationException::withMessages(['party_size' => __('For more than :n guests, please call us.', ['n' => (int) $rule('max_party')])]);
        }

        $zone = BusinessDay::timezone($branch);
        $starts = CarbonImmutable::createFromFormat('Y-m-d H:i', $data['date'].' '.$data['time'], $zone);
        if ($starts === null || $starts->lt(now($zone)->addMinutes((int) $rule('lead_minutes')))) {
            throw ValidationException::withMessages(['time' => __('Please choose a time at least :n minutes from now.', ['n' => (int) $rule('lead_minutes')])]);
        }

        $slot = max(1, (int) $rule('slot_minutes'));
        if ((($starts->hour * 60) + $starts->minute) % $slot !== 0) {
            throw ValidationException::withMessages(['time' => __('Bookings start every :n minutes.', ['n' => $slot])]);
        }

        $duration = (int) $rule('duration');
        $ends = $starts->addMinutes($duration);

        // The whole booking (start to finish) must fall inside booking hours. If the owner has set
        // explicit booking-hours windows we honour those; otherwise we fall back to the branch's
        // opening hours, which correctly handle windows that run past midnight (e.g. 12pm–2am).
        $hours = (array) $rule('hours');
        if ($hours !== []) {
            $start = $starts->format('H:i');
            $end = $ends->format('H:i');
            $open = collect($hours)->contains(fn ($h): bool => in_array($starts->isoWeekday(), array_map(intval(...), (array) ($h['days'] ?? [])), true)
                && $start >= (string) ($h['from'] ?? '00:00') && $end <= (string) ($h['until'] ?? '23:59') && $end >= $start);
            if (! $open) {
                throw ValidationException::withMessages(['time' => __('We do not take bookings at that time. Please pick another time.')]);
            }
        } elseif (! $this->withinOpeningHours($branch, $starts, $ends)) {
            throw ValidationException::withMessages(['time' => __('We are closed then. Please pick a time while we are open.')]);
        }

        // Respect the branch's seating: don't take a booking that would oversell the tables for its window.
        $seats = (int) DiningTable::query()->where('branch_id', $branch->id)->sum('seats');
        if ($seats > 0) {
            $booked = (int) Reservation::query()->where('branch_id', $branch->id)
                ->whereIn('status', [ReservationStatus::Pending, ReservationStatus::Confirmed, ReservationStatus::Seated])
                ->where('starts_at', '<', $ends->utc())->where('ends_at', '>', $starts->utc())
                ->sum('party_size');
            if ($booked + $party > $seats) {
                throw ValidationException::withMessages(['time' => __('We are fully booked at that time. Please try another time.')]);
            }
        }

        return Reservation::query()->create([
            'branch_id' => $branch->id,
            'customer_id' => $customer?->id,
            'status' => ReservationStatus::Pending,
            'name' => $data['name'],
            'phone' => $data['phone'],
            'email' => $data['email'] ?? null,
            'party_size' => $party,
            'starts_at' => $starts->utc(),
            'ends_at' => $starts->addMinutes((int) $rule('duration'))->utc(),
            'notes' => $data['notes'] ?? null,
        ]);
    }

    /**
     * Is the whole booking inside one of the branch's opening windows? Windows whose close time is
     * at or before their open time are treated as running into the next day (e.g. 12:00–02:00), so we
     * also check the previous day's window, which may still be open in the early hours.
     */
    private function withinOpeningHours(Branch $branch, CarbonImmutable $starts, CarbonImmutable $ends): bool
    {
        $hours = OpeningHour::query()->where('branch_id', $branch->id)->get(['weekday', 'opens_at', 'closes_at']);
        if ($hours->isEmpty()) {
            return true; // No opening hours recorded: don't block the booking.
        }

        foreach ([-1, 0] as $offset) {
            $day = $starts->addDays($offset)->startOfDay();
            foreach ($hours->where('weekday', $day->isoWeekday()) as $h) {
                $open = $day->setTimeFromTimeString(substr((string) $h->opens_at, 0, 5));
                $close = $day->setTimeFromTimeString(substr((string) $h->closes_at, 0, 5));
                if ($close->lessThanOrEqualTo($open)) {
                    $close = $close->addDay();
                }
                if ($starts->greaterThanOrEqualTo($open) && $ends->lessThanOrEqualTo($close)) {
                    return true;
                }
            }
        }

        return false;
    }
}
