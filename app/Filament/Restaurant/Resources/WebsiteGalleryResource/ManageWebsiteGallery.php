<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\WebsiteGalleryResource;

use App\Filament\Restaurant\Concerns\Translatable;
use App\Filament\Restaurant\Resources\WebsiteGalleryResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageWebsiteGallery extends ManageRecords
{
    protected static string $resource = WebsiteGalleryResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->mutateDataUsing(fn (array $data): array => Translatable::clean($data, ['caption']))];
    }
}
