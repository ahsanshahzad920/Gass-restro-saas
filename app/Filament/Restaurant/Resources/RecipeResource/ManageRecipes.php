<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\RecipeResource;

use App\Filament\Restaurant\Resources\RecipeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageRecipes extends ManageRecords
{
    protected static string $resource = RecipeResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
