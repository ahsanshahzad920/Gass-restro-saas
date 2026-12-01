<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\WebsiteTestimonialResource;

use App\Filament\Restaurant\Resources\WebsiteTestimonialResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageWebsiteTestimonials extends ManageRecords
{
    protected static string $resource = WebsiteTestimonialResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->mutateDataUsing(fn (array $data): array => WebsiteTestimonialResource::prepare($data))];
    }
}
