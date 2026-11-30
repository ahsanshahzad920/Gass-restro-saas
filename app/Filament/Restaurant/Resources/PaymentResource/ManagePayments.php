<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\PaymentResource;

use App\Filament\Restaurant\Concerns\ExportsFromHeader;
use App\Filament\Restaurant\Resources\PaymentResource;
use Filament\Resources\Pages\ManageRecords;

class ManagePayments extends ManageRecords
{
    use ExportsFromHeader;

    protected static string $resource = PaymentResource::class;

    protected function getHeaderActions(): array
    {
        return [...$this->exportActions('payments')];
    }
}
