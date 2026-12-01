<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\LoyaltyTransactionResource;

use App\Filament\Restaurant\Resources\LoyaltyTransactionResource;
use Filament\Resources\Pages\ManageRecords;

class ManageLoyaltyTransactions extends ManageRecords
{
    protected static string $resource = LoyaltyTransactionResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
