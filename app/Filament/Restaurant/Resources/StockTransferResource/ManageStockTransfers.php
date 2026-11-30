<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\StockTransferResource;

use App\Filament\Restaurant\Resources\StockTransferResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageStockTransfers extends ManageRecords
{
    protected static string $resource = StockTransferResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->mutateDataUsing(fn (array $data): array => [...$data, 'created_by_id' => auth()->id()])];
    }
}
