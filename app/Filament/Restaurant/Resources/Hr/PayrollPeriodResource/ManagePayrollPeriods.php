<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\Hr\PayrollPeriodResource;

use App\Filament\Restaurant\Resources\Hr\PayrollPeriodResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManagePayrollPeriods extends ManageRecords
{
    protected static string $resource = PayrollPeriodResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
