<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\LoyaltyProgramResource;

use App\Filament\Restaurant\Resources\LoyaltyProgramResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageLoyaltyPrograms extends ManageRecords
{
    protected static string $resource = LoyaltyProgramResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
