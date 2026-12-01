<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\PrinterResource;

use App\Filament\Restaurant\Resources\PrinterResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManagePrinters extends ManageRecords
{
    protected static string $resource = PrinterResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
