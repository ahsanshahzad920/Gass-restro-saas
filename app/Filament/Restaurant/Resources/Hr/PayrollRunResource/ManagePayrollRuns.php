<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\Hr\PayrollRunResource;

use App\Filament\Restaurant\Resources\Hr\PayrollRunResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManagePayrollRuns extends ManageRecords
{
    protected static string $resource = PayrollRunResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
