<?php

declare(strict_types=1);

namespace App\Observers;

use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Models\TableBlock;

/** A booking with a table holds that table: it keeps one table block in step with the booking. */
final class ReservationObserver
{
    public function saved(Reservation $reservation): void
    {
        $holds = in_array($reservation->status, [ReservationStatus::Pending, ReservationStatus::Confirmed, ReservationStatus::Seated], true);

        if (! $holds || $reservation->dining_table_id === null) {
            TableBlock::query()->where('reservation_id', $reservation->id)->delete();

            return;
        }

        TableBlock::query()->updateOrCreate(['reservation_id' => $reservation->id], [
            'dining_table_id' => $reservation->dining_table_id,
            'starts_at' => $reservation->starts_at,
            'ends_at' => $reservation->ends_at ?? $reservation->starts_at->addMinutes(90),
            'reason' => __('Booking: :name, :n people', ['name' => $reservation->name, 'n' => $reservation->party_size]),
        ]);
    }

    public function deleted(Reservation $reservation): void
    {
        TableBlock::query()->where('reservation_id', $reservation->id)->delete();
    }
}
