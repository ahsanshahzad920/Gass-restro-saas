<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\PromoBannerResource;

use App\Filament\Restaurant\Resources\PromoBannerResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManagePromoBanners extends ManageRecords
{
    protected static string $resource = PromoBannerResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->mutateDataUsing(fn (array $data): array => PromoBannerResource::prepare($data))];
    }
}
