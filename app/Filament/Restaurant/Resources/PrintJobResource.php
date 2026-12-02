<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Filament\Restaurant\Resources\PrintJobResource\ManagePrintJobs;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\PrintJob;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/** What is waiting to print, what printed and what failed. Failed and sent jobs can be printed again. */
class PrintJobResource extends RestaurantResource
{
    protected static ?string $model = PrintJob::class;

    protected static string $permission = 'printers';

    protected static ?string $module = 'pos';

    protected static ?string $slug = 'print-queue';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-list-ordered';

    protected static string|UnitEnum|null $navigationGroup = 'Team & Settings';

    protected static ?int $navigationSort = 170;

    public static function getModelLabel(): string
    {
        return __('print job');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Print queue');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        $statuses = ['queued' => __('Waiting'), 'sent' => __('Sent to agent'), 'done' => __('Printed'), 'failed' => __('Failed')];

        return $table
            ->defaultSort('created_at', 'desc')
            ->poll('15s')
            ->modifyQueryUsing(fn ($query) => $query->with(['printer', 'order']))
            ->columns([
                TextColumn::make('created_at')->label(__('When'))->dateTime(),
                TextColumn::make('printer.name')->label(__('Printer')),
                TextColumn::make('kind')->label(__('What'))->formatStateUsing(fn (string $state): string => $state === 'kitchen' ? __('Kitchen ticket') : __('Receipt')),
                TextColumn::make('order.reference')->label(__('Order'))->placeholder('—'),
                TextColumn::make('status')->label(__('Status'))->badge()->formatStateUsing(fn (string $state): string => $statuses[$state] ?? $state)
                    ->color(fn (string $state): string => ['done' => 'success', 'failed' => 'danger'][$state] ?? 'gray'),
                TextColumn::make('attempts')->label(__('Tries'))->numeric(),
                TextColumn::make('error')->label(__('Problem'))->placeholder('—')->limit(40),
            ])
            ->filters([SelectFilter::make('status')->label(__('Status'))->options($statuses)])
            ->recordActions([
                Action::make('again')->label(__('Print again'))->icon('lucide-rotate-ccw')
                    ->action(fn (PrintJob $j) => $j->forceFill(['status' => 'queued', 'error' => null])->save()),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManagePrintJobs::route('/')];
    }
}
