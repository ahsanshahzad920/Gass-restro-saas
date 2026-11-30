<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\MenuResource;

use App\Filament\Restaurant\Concerns\Translatable;
use App\Filament\Restaurant\Resources\MenuResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageMenus extends ManageRecords
{
    protected static string $resource = MenuResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->mutateDataUsing(fn (array $data): array => Translatable::clean($data, ['name', 'description']))];
    }
}
