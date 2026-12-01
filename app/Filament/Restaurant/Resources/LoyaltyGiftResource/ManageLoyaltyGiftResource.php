<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\LoyaltyGiftResource;

use App\Filament\Restaurant\Resources\LoyaltyGiftResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageLoyaltyGiftResource extends ManageRecords
{
    protected static string $resource = LoyaltyGiftResource::class;

    protected function getHeaderActions(): array
    {
        return LoyaltyGiftResource::canCreate() ? [CreateAction::make()] : [];
    }
}
