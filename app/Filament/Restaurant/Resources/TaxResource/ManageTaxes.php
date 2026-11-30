<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\TaxResource;

use App\Filament\Restaurant\Concerns\ExportsFromHeader;
use App\Filament\Restaurant\Resources\TaxResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageTaxes extends ManageRecords
{
    use ExportsFromHeader;

    protected static string $resource = TaxResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make(), ...$this->exportActions('taxes')];
    }
}
