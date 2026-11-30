<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\FloorResource;

use App\Filament\Restaurant\Resources\FloorResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageFloors extends ManageRecords
{
    protected static string $resource = FloorResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
