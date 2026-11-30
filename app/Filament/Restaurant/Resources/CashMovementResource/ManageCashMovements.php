<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\CashMovementResource;

use App\Filament\Restaurant\Resources\CashMovementResource;
use Filament\Resources\Pages\ManageRecords;

class ManageCashMovements extends ManageRecords
{
    protected static string $resource = CashMovementResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
