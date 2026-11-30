<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Concerns;

use App\Filament\Restaurant\Pages\DataTransfers;
use App\Jobs\RunDataExport;
use App\Models\DataExport;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Notifications\Notification;

/** Adds "Export" and "Export history" to a list screen's header. */
trait ExportsFromHeader
{
    /** @return list<Action> */
    protected function exportActions(string $dataset): array
    {
        $allowed = fn (): bool => auth()->user()?->can("{$dataset}.export") ?? false;

        return [
            Action::make('export')
                ->label(__('Export'))->icon('lucide-download')->color('gray')
                ->visible($allowed)
                ->schema([Radio::make('format')->label(__('Format'))->options(['csv' => 'CSV', 'xlsx' => 'Excel (XLSX)'])->default('csv')->required()])
                ->action(function (array $data) use ($dataset): void {
                    $export = DataExport::query()->create(['user_id' => auth()->id(), 'dataset' => $dataset, 'format' => $data['format'], 'status' => 'queued']);
                    RunDataExport::dispatch($export->id);
                    Notification::make()->success()->title(__('Export started'))->body(__('The bell will tell you when it is ready.'))->send();
                }),
            Action::make('exportHistory')
                ->label(__('Export history'))->icon('lucide-history')->color('gray')->link()
                ->visible($allowed)
                ->url(fn (): string => DataTransfers::getUrl(['dataset' => $dataset])),
        ];
    }
}
