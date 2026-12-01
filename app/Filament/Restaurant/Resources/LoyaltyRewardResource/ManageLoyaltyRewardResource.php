<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\LoyaltyRewardResource;

use App\Filament\Restaurant\Resources\LoyaltyRewardResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageLoyaltyRewardResource extends ManageRecords
{
    protected static string $resource = LoyaltyRewardResource::class;

    protected function getHeaderActions(): array
    {
        return LoyaltyRewardResource::canCreate() ? [CreateAction::make()] : [];
    }
}
