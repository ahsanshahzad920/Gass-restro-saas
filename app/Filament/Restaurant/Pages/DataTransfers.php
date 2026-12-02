<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Pages;

use App\Jobs\ExportRestaurantData;
use App\Models\DataExport;
use App\Models\DataImport;
use App\Support\DataTransfer\Datasets;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Url;
use UnitEnum;

/** Export history per table, import reports, and the owner's full data export. */
class DataTransfers extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = 'lucide-archive';

    protected static string|UnitEnum|null $navigationGroup = 'Team & Settings';

    protected static ?int $navigationSort = 90;

    protected static ?string $slug = 'exports';

    protected string $view = 'filament.restaurant.data-transfers';

    #[Url]
    public ?string $dataset = null;

    public static function getNavigationLabel(): string
    {
        return __('Exports and imports');
    }

    public function getTitle(): string
    {
        return __('Exports and imports');
    }

    /** Anyone who may export at least one table, or the whole restaurant. */
    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null && ($user->can('data.export') || collect(Datasets::all())->contains(fn ($set) => $user->can($set->permission().'.export')));
    }

    /** @return list<string> */
    private function allowedDatasets(): array
    {
        $user = auth()->user();
        $keys = array_values(array_filter(array_keys(Datasets::all()), fn (string $key): bool => $user?->can(Datasets::get($key)->permission().'.export') ?? false));

        return $user?->can('data.export') ? [...$keys, DataExport::EVERYTHING] : $keys;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => DataExport::query()->with('user')->whereIn('dataset', $this->allowedDatasets())
                ->when($this->dataset, fn (Builder $q) => $q->where('dataset', $this->dataset)))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('dataset')->label(__('Table'))->formatStateUsing(fn (string $state): string => $state === DataExport::EVERYTHING ? __('Everything') : Datasets::get($state)->label()),
                TextColumn::make('format')->label(__('Format'))->formatStateUsing(fn (string $state): string => strtoupper($state)),
                TextColumn::make('status')->label(__('Status'))->badge()->formatStateUsing(fn (string $state): string => __(ucfirst($state)))
                    ->color(fn (string $state): string => ['done' => 'success', 'failed' => 'danger'][$state] ?? 'gray'),
                TextColumn::make('rows')->label(__('Rows'))->numeric(),
                TextColumn::make('user.name')->label(__('Asked by')),
                TextColumn::make('created_at')->label(__('Asked at'))->dateTime(),
                TextColumn::make('expires_at')->label(__('Link expires'))->since()->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('dataset')->label(__('Table'))
                    ->options(fn (): array => collect($this->allowedDatasets())->mapWithKeys(fn (string $k): array => [$k => $k === DataExport::EVERYTHING ? __('Everything') : Datasets::get($k)->label()])->all()),
            ])
            ->recordActions([
                Action::make('download')->label(__('Download'))->icon('lucide-download')
                    ->visible(fn (DataExport $record): bool => $record->user_id === auth()->id() && $record->isDownloadable())
                    ->url(fn (DataExport $record): string => $record->downloadUrl()),
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('everything')
                ->label(__('Export all restaurant data'))->icon('lucide-package')
                ->visible(fn (): bool => auth()->user()?->can('data.export') ?? false)
                ->requiresConfirmation()
                ->modalDescription(__('We will put every table in a zip file and email you a link. The link works for 24 hours. PINs, passwords and secrets are left out.'))
                ->action(function (): void {
                    $export = DataExport::query()->create(['user_id' => auth()->id(), 'dataset' => DataExport::EVERYTHING, 'format' => 'zip', 'status' => 'queued']);
                    ExportRestaurantData::dispatch($export->id);
                    Notification::make()->success()->title(__('Export started'))->body(__('We will email you when it is ready.'))->send();
                }),
        ];
    }

    /** @return Collection<int, DataImport> */
    public function imports(): Collection
    {
        return DataImport::query()->with('user')->latest()->limit(10)->get();
    }
}
