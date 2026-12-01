<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\ContactMessageResource;

use App\Filament\Restaurant\Resources\ContactMessageResource;
use Filament\Resources\Pages\ManageRecords;

class ManageContactMessages extends ManageRecords
{
    protected static string $resource = ContactMessageResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
