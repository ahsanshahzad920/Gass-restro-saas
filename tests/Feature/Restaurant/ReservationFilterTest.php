<?php

declare(strict_types=1);

use App\Enums\ReservationStatus;
use App\Filament\Restaurant\Resources\ReservationResource\ManageReservations;
use App\Models\Branch;
use App\Models\Reservation;
use Livewire\Livewire;

/*
 * #17 The list used to default to a hidden Day = today, so a booking made for tomorrow vanished.
 * It now defaults to "Upcoming" (today onward), with past bookings one filter change away.
 */

it('defaults to upcoming bookings and hides past ones until asked', function (): void {
    $tenant = withAllModules(restaurant());
    inPanel($tenant);
    $branch = Branch::query()->firstOrFail();
    $make = fn (string $name, $at) => (new Reservation)->forceFill([
        'branch_id' => $branch->id, 'status' => ReservationStatus::Confirmed, 'name' => $name, 'phone' => '0400000000',
        'party_size' => 2, 'starts_at' => $at, 'ends_at' => $at->copy()->addHour(),
    ])->save();

    $make('Tomorrow guest', now()->addDay());
    $make('Yesterday guest', now()->subDay());

    $tomorrow = Reservation::query()->where('name', 'Tomorrow guest')->firstOrFail();
    $yesterday = Reservation::query()->where('name', 'Yesterday guest')->firstOrFail();

    // Default "Upcoming": tomorrow's booking shows, yesterday's does not.
    Livewire::test(ManageReservations::class)
        ->assertCanSeeTableRecords([$tomorrow])
        ->assertCanNotSeeTableRecords([$yesterday]);

    // "All" shows both.
    Livewire::test(ManageReservations::class)
        ->filterTable('period', 'all')
        ->assertCanSeeTableRecords([$tomorrow, $yesterday]);
})->group('browser');
