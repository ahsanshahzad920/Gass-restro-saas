<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\PrintJobResource;

use App\Filament\Restaurant\Resources\PrintJobResource;
use Filament\Resources\Pages\ManageRecords;

class ManagePrintJobs extends ManageRecords
{
    protected static string $resource = PrintJobResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
