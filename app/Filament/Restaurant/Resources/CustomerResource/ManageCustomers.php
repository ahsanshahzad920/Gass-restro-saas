<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\CustomerResource;

use App\Filament\Restaurant\Concerns\ExportsFromHeader;
use App\Filament\Restaurant\Resources\CustomerResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageCustomers extends ManageRecords
{
    use ExportsFromHeader;

    protected static string $resource = CustomerResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make(), ...$this->exportActions('customers')];
    }
}
