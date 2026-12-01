<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\WebsitePageResource;

use App\Filament\Restaurant\Resources\WebsitePageResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageWebsitePages extends ManageRecords
{
    protected static string $resource = WebsitePageResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->mutateDataUsing(fn (array $data): array => WebsitePageResource::prepare($data))];
    }
}
