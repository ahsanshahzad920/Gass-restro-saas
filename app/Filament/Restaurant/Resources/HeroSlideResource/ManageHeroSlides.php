<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\HeroSlideResource;

use App\Filament\Restaurant\Resources\HeroSlideResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageHeroSlides extends ManageRecords
{
    protected static string $resource = HeroSlideResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->mutateDataUsing(fn (array $data): array => HeroSlideResource::prepare($data))];
    }
}
