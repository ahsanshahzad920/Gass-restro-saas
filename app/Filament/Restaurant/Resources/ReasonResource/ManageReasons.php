<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\ReasonResource;

use App\Filament\Restaurant\Concerns\Translatable;
use App\Filament\Restaurant\Resources\ReasonResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageReasons extends ManageRecords
{
    protected static string $resource = ReasonResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->mutateDataUsing(fn (array $data): array => Translatable::clean($data, ['label']))];
    }
}
