<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\PrintAgentResource;

use App\Filament\Restaurant\Resources\PrintAgentResource;
use App\Models\PrintAgent;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Str;

class ManagePrintAgents extends ManageRecords
{
    protected static string $resource = PrintAgentResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()
            ->mutateDataUsing(fn (array $data): array => [...$data, 'token_hash' => hash('sha256', Str::random(40))])
            ->after(fn (PrintAgent $record) => PrintAgentResource::issueToken($record))];
    }
}
