<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\ZoneResource;

use App\Filament\Restaurant\Resources\ZoneResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageZones extends ManageRecords
{
    protected static string $resource = ZoneResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
