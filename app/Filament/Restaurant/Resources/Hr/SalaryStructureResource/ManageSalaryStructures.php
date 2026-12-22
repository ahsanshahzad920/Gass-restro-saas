<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\Hr\SalaryStructureResource;

use App\Filament\Restaurant\Resources\Hr\SalaryStructureResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageSalaryStructures extends ManageRecords
{
    protected static string $resource = SalaryStructureResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
