<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\Hr\TaxPolicyResource;

use App\Filament\Restaurant\Resources\Hr\TaxPolicyResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageTaxPolicies extends ManageRecords
{
    protected static string $resource = TaxPolicyResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
