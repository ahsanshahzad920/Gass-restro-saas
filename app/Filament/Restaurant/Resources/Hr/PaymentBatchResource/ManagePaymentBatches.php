<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\Hr\PaymentBatchResource;

use App\Filament\Restaurant\Resources\Hr\PaymentBatchResource;
use Filament\Resources\Pages\ManageRecords;

class ManagePaymentBatches extends ManageRecords
{
    protected static string $resource = PaymentBatchResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
