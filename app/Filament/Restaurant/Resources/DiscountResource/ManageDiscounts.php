<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\DiscountResource;

use App\Filament\Restaurant\Resources\DiscountResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageDiscounts extends ManageRecords
{
    protected static string $resource = DiscountResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->mutateDataUsing(fn (array $data): array => DiscountResource::prepare($data)),
        ];
    }
}
