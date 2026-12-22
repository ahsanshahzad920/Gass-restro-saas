<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\ProductResource;

use App\Filament\Restaurant\Concerns\ExportsFromHeader;
use App\Filament\Restaurant\Concerns\Translatable;
use App\Filament\Restaurant\Resources\ProductResource;
use App\Models\MenuItem;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageProducts extends ManageRecords
{
    use ExportsFromHeader;

    protected static string $resource = ProductResource::class;

    /** Hint for the owner: dishes without a photo show as text-only cards on the website menu. */
    public function getSubheading(): ?string
    {
        $missing = MenuItem::query()->where('is_active', true)->whereDoesntHave('media', fn ($q) => $q->where('collection_name', 'photo'))->count();

        return $missing > 0 ? trans_choice(':n dish has no photo yet. Dishes with a photo sell better on your website menu.|:n dishes have no photo yet. Dishes with a photo sell better on your website menu.', $missing, ['n' => $missing]) : null;
    }

    protected function getHeaderActions(): array
    {
        return [
            // "Create & create another" keeps the same modal (and its FilePond photo field) mounted; the
            // second upload then hangs. Disable it so each product is created in a fresh modal.
            CreateAction::make()->createAnother(false)
                ->mutateDataUsing(fn (array $data): array => Translatable::clean($data, ['name', 'description'])),
            ...$this->exportActions('products'),
        ];
    }
}
