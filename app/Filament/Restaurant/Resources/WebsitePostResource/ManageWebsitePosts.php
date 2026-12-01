<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\WebsitePostResource;

use App\Filament\Restaurant\Resources\WebsitePostResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageWebsitePosts extends ManageRecords
{
    protected static string $resource = WebsitePostResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->mutateDataUsing(fn (array $data): array => WebsitePostResource::prepare($data))];
    }
}
