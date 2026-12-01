<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\GiftCardBatchResource;

use App\Filament\Restaurant\Resources\GiftCardBatchResource;
use App\Models\GiftCardBatch;
use App\Support\Growth\GiftCards;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageGiftCardBatches extends ManageRecords
{
    protected static string $resource = GiftCardBatchResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->mutateDataUsing(fn (array $data): array => [...$data, 'created_by_id' => auth()->id()])->after(fn (GiftCardBatch $record) => app(GiftCards::class)->batch($record, auth()->user()))];
    }
}
