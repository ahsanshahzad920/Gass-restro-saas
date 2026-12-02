<?php

declare(strict_types=1);

namespace App\Filament\Platform;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

/** The one list page every platform resource uses: table plus modal create/edit. */
abstract class ManagePage extends ManageRecords
{
    protected function getHeaderActions(): array
    {
        return static::getResource()::canCreate() ? [CreateAction::make()] : [];
    }
}
