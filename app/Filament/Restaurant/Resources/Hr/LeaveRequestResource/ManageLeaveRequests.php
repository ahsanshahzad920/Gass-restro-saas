<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\Hr\LeaveRequestResource;

use App\Filament\Restaurant\Resources\Hr\LeaveRequestResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageLeaveRequests extends ManageRecords
{
    protected static string $resource = LeaveRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
