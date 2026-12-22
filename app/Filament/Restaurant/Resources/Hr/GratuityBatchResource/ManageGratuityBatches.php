<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\Hr\GratuityBatchResource;

use App\Filament\Restaurant\Resources\Hr\GratuityBatchResource;
use App\Models\Hr\GratuityBatch;
use App\Support\Hr\Gratuities;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageGratuityBatches extends ManageRecords
{
    protected static string $resource = GratuityBatchResource::class;

    protected function getHeaderActions(): array
    {
        // Creating a batch immediately collects that period's POS tips for the branch.
        return [CreateAction::make()->after(fn (GratuityBatch $record) => app(Gratuities::class)->collect($record))];
    }
}
