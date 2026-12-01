<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\GiftCardTransactionResource;

use App\Filament\Restaurant\Resources\GiftCardTransactionResource;
use Filament\Resources\Pages\ManageRecords;

class ManageGiftCardTransactions extends ManageRecords
{
    protected static string $resource = GiftCardTransactionResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
