<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\TableResource;

use App\Filament\Restaurant\Resources\TableResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageTables extends ManageRecords
{
    protected static string $resource = TableResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
