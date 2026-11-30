<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\IngredientResource;

use App\Filament\Restaurant\Concerns\ExportsFromHeader;
use App\Filament\Restaurant\Resources\IngredientResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageIngredients extends ManageRecords
{
    use ExportsFromHeader;

    protected static string $resource = IngredientResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make(), ...$this->exportActions('ingredients')];
    }
}
