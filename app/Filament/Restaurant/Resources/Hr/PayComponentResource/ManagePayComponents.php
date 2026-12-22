<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\Hr\PayComponentResource;

use App\Filament\Restaurant\Resources\Hr\PayComponentResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManagePayComponents extends ManageRecords
{
    protected static string $resource = PayComponentResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
