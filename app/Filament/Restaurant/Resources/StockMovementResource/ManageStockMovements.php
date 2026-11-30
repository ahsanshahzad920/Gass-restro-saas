<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\StockMovementResource;

use App\Filament\Restaurant\Resources\StockMovementResource;
use Filament\Resources\Pages\ManageRecords;

class ManageStockMovements extends ManageRecords
{
    protected static string $resource = StockMovementResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
