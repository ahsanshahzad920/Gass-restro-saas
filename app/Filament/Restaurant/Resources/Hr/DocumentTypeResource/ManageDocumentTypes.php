<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\Hr\DocumentTypeResource;

use App\Filament\Restaurant\Resources\Hr\DocumentTypeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageDocumentTypes extends ManageRecords
{
    protected static string $resource = DocumentTypeResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
