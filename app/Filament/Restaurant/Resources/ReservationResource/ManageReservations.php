<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\ReservationResource;

use App\Filament\Restaurant\Resources\ReservationResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageReservations extends ManageRecords
{
    protected static string $resource = ReservationResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->mutateDataUsing(fn (array $data): array => ReservationResource::prepare($data))];
    }
}
