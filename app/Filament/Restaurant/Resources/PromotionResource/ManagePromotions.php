<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\PromotionResource;

use App\Filament\Restaurant\Resources\PromotionResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManagePromotions extends ManageRecords
{
    protected static string $resource = PromotionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->mutateDataUsing(fn (array $data): array => PromotionResource::prepare($data)),
        ];
    }
}
