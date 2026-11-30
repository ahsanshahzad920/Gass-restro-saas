<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\OrderResource;

use App\Filament\Restaurant\Concerns\ExportsFromHeader;
use App\Filament\Restaurant\Resources\OrderResource;
use Filament\Resources\Pages\ManageRecords;

class ManageOrders extends ManageRecords
{
    use ExportsFromHeader;

    protected static string $resource = OrderResource::class;

    protected function getHeaderActions(): array
    {
        return [...$this->exportActions('orders')];
    }
}
