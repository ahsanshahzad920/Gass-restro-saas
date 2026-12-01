<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\WebsiteFaqResource;

use App\Filament\Restaurant\Resources\WebsiteFaqResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageWebsiteFaqs extends ManageRecords
{
    protected static string $resource = WebsiteFaqResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->mutateDataUsing(fn (array $data): array => WebsiteFaqResource::prepare($data))];
    }
}
