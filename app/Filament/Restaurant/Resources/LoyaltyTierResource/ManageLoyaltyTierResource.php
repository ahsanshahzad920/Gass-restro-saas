<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\LoyaltyTierResource;

use App\Filament\Restaurant\Resources\LoyaltyTierResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageLoyaltyTierResource extends ManageRecords
{
    protected static string $resource = LoyaltyTierResource::class;

    protected function getHeaderActions(): array
    {
        return LoyaltyTierResource::canCreate() ? [CreateAction::make()] : [];
    }
}
