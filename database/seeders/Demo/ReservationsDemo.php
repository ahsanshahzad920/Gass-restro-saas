<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Enums\ReservationStatus;
use App\Models\Branch;
use App\Models\DiningTable;
use App\Models\Reservation;
use App\Models\WaitlistEntry;

/** Bookings over the last two weeks and the next few days, and two walk-ins waiting now. */
final class ReservationsDemo
{
    public static function run(): void
    {
        if (Reservation::query()->exists()) {
            return;
        }

        $branch = Branch::query()->where('is_default', true)->firstOrFail();
        $tables = DiningTable::query()->where('branch_id', $branch->id)->orderBy('sort')->get();
        $names = ['Chiamaka', 'Tom', 'Nadia', 'Kwesi', 'Priya', 'Liam', 'Fatima', 'Jabu', 'Ana', 'Yusuf'];

        foreach (range(-14, 4) as $day) {
            foreach ([0, 1] as $slot) {
                $starts = now()->startOfDay()->addDays($day)->setTime(18 + $slot, $slot ? 30 : 0);
                $status = $day < 0 ? ([ReservationStatus::Completed, ReservationStatus::Completed, ReservationStatus::NoShow, ReservationStatus::Canceled][($day + $slot) & 3]) : ReservationStatus::Confirmed;
                $table = $tables[($day + 14 + $slot) % $tables->count()];
                (new Reservation)->forceFill([
                    'branch_id' => $branch->id, 'dining_table_id' => $table->id, 'status' => $status, 'name' => $names[($day + 14 + $slot) % 10],
                    'phone' => '04'.random_int(10000000, 99999999), 'party_size' => min($table->seats, 2 + (($day + $slot) & 3)),
                    'starts_at' => $starts, 'ends_at' => $starts->copy()->addMinutes(90),
                ])->save();
            }
        }

        WaitlistEntry::query()->create(['branch_id' => $branch->id, 'name' => 'Sipho', 'phone' => '0412345678', 'party_size' => 4, 'quoted_minutes' => 20, 'status' => 'waiting']);
        WaitlistEntry::query()->create(['branch_id' => $branch->id, 'name' => 'Grace', 'party_size' => 2, 'quoted_minutes' => 10, 'status' => 'waiting']);
    }
}
