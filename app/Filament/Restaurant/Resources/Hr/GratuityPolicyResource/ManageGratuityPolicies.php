<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\Hr\GratuityPolicyResource;

use App\Filament\Restaurant\Resources\Hr\GratuityPolicyResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageGratuityPolicies extends ManageRecords
{
    protected static string $resource = GratuityPolicyResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
