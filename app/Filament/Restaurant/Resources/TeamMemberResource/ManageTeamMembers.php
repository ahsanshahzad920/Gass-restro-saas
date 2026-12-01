<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\TeamMemberResource;

use App\Filament\Restaurant\Resources\TeamMemberResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageTeamMembers extends ManageRecords
{
    protected static string $resource = TeamMemberResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->mutateDataUsing(fn (array $data): array => TeamMemberResource::prepare($data))];
    }
}
