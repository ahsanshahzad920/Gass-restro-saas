<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\Hr\GeofenceResource;

use App\Filament\Restaurant\Resources\Hr\GeofenceResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageGeofences extends ManageRecords
{
    protected static string $resource = GeofenceResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
