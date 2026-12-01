<?php

declare(strict_types=1);

namespace App\Actions\Site;

use App\Enums\ReservationStatus;
use App\Models\Branch;
use App\Models\Customer;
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

        $hours = (array) $rule('hours');
        $clock = $starts->format('H:i');
        if ($hours !== [] && ! collect($hours)->contains(fn ($h): bool => in_array($starts->isoWeekday(), array_map(intval(...), (array) ($h['days'] ?? [])), true)
            && $clock >= (string) ($h['from'] ?? '00:00') && $clock <= (string) ($h['until'] ?? '23:59'))) {
            throw ValidationException::withMessages(['time' => __('We do not take bookings at that time. Please pick another time.')]);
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
}
