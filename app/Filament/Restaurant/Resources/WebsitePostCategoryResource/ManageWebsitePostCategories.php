<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\WebsitePostCategoryResource;

use App\Filament\Restaurant\Concerns\Translatable;
use App\Filament\Restaurant\Resources\WebsitePostCategoryResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageWebsitePostCategories extends ManageRecords
{
    protected static string $resource = WebsitePostCategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->mutateDataUsing(fn (array $data): array => Translatable::clean($data, ['name']))];
    }
}
