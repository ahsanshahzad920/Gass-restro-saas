<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\RegisterResource;

use App\Filament\Restaurant\Resources\RegisterResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageRegisters extends ManageRecords
{
    protected static string $resource = RegisterResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
