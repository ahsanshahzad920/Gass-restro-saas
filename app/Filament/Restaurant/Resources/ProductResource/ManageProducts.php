<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\ProductResource;

use App\Filament\Restaurant\Concerns\ExportsFromHeader;
use App\Filament\Restaurant\Concerns\Translatable;
use App\Filament\Restaurant\Resources\ProductResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageProducts extends ManageRecords
{
    use ExportsFromHeader;

    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->mutateDataUsing(fn (array $data): array => Translatable::clean($data, ['name', 'description'])), ...$this->exportActions('products')];
    }
}
