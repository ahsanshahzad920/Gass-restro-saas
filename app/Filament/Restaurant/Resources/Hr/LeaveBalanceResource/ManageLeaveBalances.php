<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\Hr\LeaveBalanceResource;

use App\Filament\Restaurant\Resources\Hr\LeaveBalanceResource;
use Filament\Resources\Pages\ManageRecords;

class ManageLeaveBalances extends ManageRecords
{
    protected static string $resource = LeaveBalanceResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
