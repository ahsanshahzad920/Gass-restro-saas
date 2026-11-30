<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\PurchaseResource;

use App\Filament\Restaurant\Resources\PurchaseResource;
use App\Models\Purchase;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManagePurchases extends ManageRecords
{
    protected static string $resource = PurchaseResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->mutateDataUsing(fn (array $data): array => [...$data, 'created_by_id' => auth()->id()])->after(fn (Purchase $record) => PurchaseResource::total($record))];
    }
}
