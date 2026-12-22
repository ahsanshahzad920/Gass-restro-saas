<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\Hr\LeavePolicyResource;

use App\Filament\Restaurant\Resources\Hr\LeavePolicyResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageLeavePolicies extends ManageRecords
{
    protected static string $resource = LeavePolicyResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
