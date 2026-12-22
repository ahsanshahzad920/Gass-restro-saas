<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\Hr\SalaryProfileResource;

use App\Filament\Restaurant\Resources\Hr\SalaryProfileResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageSalaryProfiles extends ManageRecords
{
    protected static string $resource = SalaryProfileResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
