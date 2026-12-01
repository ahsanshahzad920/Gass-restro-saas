<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\LoyaltyPromotionResource;

use App\Filament\Restaurant\Resources\LoyaltyPromotionResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageLoyaltyPromotionResource extends ManageRecords
{
    protected static string $resource = LoyaltyPromotionResource::class;

    protected function getHeaderActions(): array
    {
        return LoyaltyPromotionResource::canCreate() ? [CreateAction::make()] : [];
    }
}
