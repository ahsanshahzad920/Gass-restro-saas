<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\PosSessionResource;

use App\Filament\Restaurant\Resources\PosSessionResource;
use Filament\Resources\Pages\ManageRecords;

class ManagePosSessions extends ManageRecords
{
    protected static string $resource = PosSessionResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
