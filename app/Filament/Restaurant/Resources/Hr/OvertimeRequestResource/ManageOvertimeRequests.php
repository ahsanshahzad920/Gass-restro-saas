<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\Hr\OvertimeRequestResource;

use App\Filament\Restaurant\Resources\Hr\OvertimeRequestResource;
use Filament\Resources\Pages\ManageRecords;

class ManageOvertimeRequests extends ManageRecords
{
    protected static string $resource = OvertimeRequestResource::class;

    protected function getHeaderActions(): array
    {
        return []; // overtime requests are created by the attendance engine, not by hand
    }
}
