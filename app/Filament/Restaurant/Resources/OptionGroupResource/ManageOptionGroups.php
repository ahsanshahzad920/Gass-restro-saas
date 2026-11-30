<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\OptionGroupResource;

use App\Filament\Restaurant\Resources\OptionGroupResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageOptionGroups extends ManageRecords
{
    protected static string $resource = OptionGroupResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
