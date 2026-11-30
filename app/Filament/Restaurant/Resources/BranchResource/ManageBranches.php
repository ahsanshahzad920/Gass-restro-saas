<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\BranchResource;

use App\Filament\Restaurant\Concerns\ExportsFromHeader;
use App\Filament\Restaurant\Resources\BranchResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageBranches extends ManageRecords
{
    use ExportsFromHeader;

    protected static string $resource = BranchResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make(), ...$this->exportActions('branches')];
    }
}
