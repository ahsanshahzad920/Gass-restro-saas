<?php

declare(strict_types=1);

use App\Enums\ReservationStatus;
use App\Filament\Restaurant\Resources\ReservationResource\ManageReservations;
use App\Filament\Restaurant\Resources\WaitlistResource\ManageWaitlist;
use App\Models\Branch;
use App\Models\DiningTable;
use App\Models\Reservation;
use App\Models\TableBlock;
use App\Models\WaitlistEntry;

it('Reservations: owner opens every screen, other restaurants stay hidden, a booking holds its table', function (): void {
    $other = withAllModules(restaurant('second-place'));
    $foreign = $other->run(function (): array {
        $branch = Branch::query()->firstOrFail();
        $table = DiningTable::query()->create(['branch_id' => $branch->id, 'name' => 'X1', 'seats' => 4]);
        $reservation = (new Reservation)->forceFill(['branch_id' => $branch->id, 'dining_table_id' => $table->id, 'status' => ReservationStatus::Confirmed, 'name' => 'Theirs', 'phone' => '0400000000', 'party_size' => 2, 'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHour()]);
        $reservation->save();
        expect(TableBlock::query()->where('reservation_id', $reservation->id)->exists())->toBeTrue();

        return [ManageReservations::class => [$reservation], ManageWaitlist::class => [WaitlistEntry::query()->create(['branch_id' => $branch->id, 'name' => 'Theirs', 'party_size' => 2])]];
    });

    moduleSmoke(withAllModules(restaurant()), $other, ['reservations', 'waitlist', 'reservation-analytics'], $foreign);
});
