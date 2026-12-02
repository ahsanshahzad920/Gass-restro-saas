<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Pages;

use App\Jobs\ExportRestaurantData;
use App\Models\DataExport;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Owner-only backups of the restaurant's own data: a zip of every table (secrets left out),
 * made in the background and downloaded through a signed link that only the owner can use.
 * Whole-platform database backups are separate and run on spatie/laravel-backup.
 */
class Backups extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = 'lucide-database-backup';

    protected static string|UnitEnum|null $navigationGroup = 'Team & Settings';

    protected static ?int $navigationSort = 100;

    protected static ?string $slug = 'backups';

    protected string $view = 'filament.restaurant.table-page';

    public static function getNavigationLabel(): string
    {
        return __('Backups');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('data.export') ?? false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => DataExport::query()->with('user')->where('dataset', DataExport::EVERYTHING))
            ->defaultSort('created_at', 'desc')
            ->poll('10s')
            ->columns([
                TextColumn::make('created_at')->label(__('Made'))->dateTime(),
                TextColumn::make('status')->label(__('Status'))->badge()->formatStateUsing(fn (string $state): string => __(ucfirst($state)))
                    ->color(fn (string $state): string => ['done' => 'success', 'failed' => 'danger'][$state] ?? 'gray'),
                TextColumn::make('rows')->label(__('Rows'))->numeric(),
                TextColumn::make('user.name')->label(__('By')),
                TextColumn::make('expires_at')->label(__('Link expires'))->since()->placeholder('—'),
            ])
            ->recordActions([
                Action::make('download')->label(__('Download'))->icon('lucide-download')
                    ->visible(fn (DataExport $r): bool => $r->user_id === auth()->id() && $r->isDownloadable())
                    ->url(fn (DataExport $r): string => $r->downloadUrl()),
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('backup')->label(__('Make a backup now'))->icon('lucide-database-backup')
                ->requiresConfirmation()
                ->modalDescription(__('Every table goes into a zip file. You get an email and a bell notification with a link that works for 24 hours. PINs, passwords and secrets are left out.'))
                ->action(function (): void {
                    $export = DataExport::query()->create(['user_id' => auth()->id(), 'dataset' => DataExport::EVERYTHING, 'format' => 'zip', 'status' => 'queued']);
                    ExportRestaurantData::dispatch($export->id);
                    Notification::make()->success()->title(__('Backup started'))->send();
                }),
        ];
    }
}
