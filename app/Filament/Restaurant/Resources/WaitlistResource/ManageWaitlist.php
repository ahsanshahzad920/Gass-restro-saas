<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\WaitlistResource;

use App\Filament\Restaurant\Resources\WaitlistResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageWaitlist extends ManageRecords
{
    protected static string $resource = WaitlistResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
