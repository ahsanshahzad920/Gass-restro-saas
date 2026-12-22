<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\Hr\AttendancePolicyResource;

use App\Filament\Restaurant\Resources\Hr\AttendancePolicyResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageAttendancePolicies extends ManageRecords
{
    protected static string $resource = AttendancePolicyResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
