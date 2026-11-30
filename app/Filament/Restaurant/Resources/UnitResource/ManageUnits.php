<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\UnitResource;

use App\Filament\Restaurant\Resources\UnitResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageUnits extends ManageRecords
{
    protected static string $resource = UnitResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
