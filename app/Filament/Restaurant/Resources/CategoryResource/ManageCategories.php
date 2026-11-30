<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\CategoryResource;

use App\Filament\Restaurant\Concerns\Translatable;
use App\Filament\Restaurant\Resources\CategoryResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageCategories extends ManageRecords
{
    protected static string $resource = CategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->mutateDataUsing(fn (array $data): array => Translatable::clean($data, ['name', 'description']))];
    }
}
