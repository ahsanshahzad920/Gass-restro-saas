<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Enums\DiningTableStatus;
use App\Filament\Restaurant\Resources\TableResource\ManageTables;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\DiningTable;
use App\Models\TableBlock;
use App\Support\Tables\TableQr;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;
use UnitEnum;

class TableResource extends RestaurantResource
{
    protected static ?string $model = DiningTable::class;

    protected static string $permission = 'tables';

    protected static ?string $module = 'floors';

    protected static ?string $slug = 'tables';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-armchair';

    protected static string|UnitEnum|null $navigationGroup = 'Floor';

    protected static ?int $navigationSort = 30;

    public static function getModelLabel(): string
    {
        return __('table');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Tables');
    }

    /** @return array<string, string> */
    public static function statuses(): array
    {
        return [
            DiningTableStatus::Available->value => __('Available'),
            DiningTableStatus::Occupied->value => __('Occupied'),
            DiningTableStatus::Reserved->value => __('Reserved'),
            DiningTableStatus::OutOfService->value => __('Out of service'),
        ];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            FloorResource::branchField()->live(),
            Select::make('dining_area_id')->label(__('Zone'))->native()
                ->relationship('diningArea', 'name', fn ($query, Get $get) => $query->where('branch_id', $get('branch_id'))),
            TextInput::make('name')->label(__('Name'))->required()->maxLength(32)->placeholder('T12'),
            TextInput::make('seats')->label(__('Seats'))->integer()->minValue(1)->maxValue(60)->default(4)->required(),
            Select::make('shape')->label(__('Shape'))->native()->default('square')
                ->options(['square' => __('Square'), 'round' => __('Round'), 'long' => __('Long')]),
            Toggle::make('is_active')->label(__('In use'))->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->reorderable('sort')
            ->defaultSort('sort')
            ->modifyQueryUsing(fn ($query) => $query->with(['branch', 'diningArea']))
            ->columns([
                TextColumn::make('name')->label(__('Table'))->searchable(),
                TextColumn::make('seats')->label(__('Seats'))->numeric(),
                TextColumn::make('diningArea.name')->label(__('Zone'))->placeholder('—'),
                TextColumn::make('branch.name')->label(__('Branch'))->badge()->color('gray'),
                TextColumn::make('status')->label(__('Status'))->badge()
                    ->formatStateUsing(fn ($state): string => static::statuses()[$state instanceof DiningTableStatus ? $state->value : $state] ?? (string) $state)
                    ->color(fn ($state): string => match ($state instanceof DiningTableStatus ? $state->value : $state) {
                        'available' => 'success', 'occupied' => 'warning', 'reserved' => 'info', default => 'gray',
                    }),
                ToggleColumn::make('is_active')->label(__('In use'))->disabled(fn (): bool => ! static::allowed('update')),
            ])
            ->filters([
                SelectFilter::make('branch_id')->label(__('Branch'))->relationship('branch', 'name'),
                SelectFilter::make('dining_area_id')->label(__('Zone'))->relationship('diningArea', 'name'),
                SelectFilter::make('status')->label(__('Status'))->options(static::statuses()),
            ])
            ->recordActions([ActionGroup::make([
                Action::make('qr')->label(__('QR code'))->icon('lucide-qr-code')
                    ->visible(fn (): bool => static::allowed('qr'))
                    ->modalSubmitAction(false)
                    ->modalContent(fn (DiningTable $record): HtmlString => new HtmlString(view('filament.restaurant.table-qr', [
                        'table' => $record, 'svg' => TableQr::svg($record), 'url' => TableQr::url($record),
                    ])->render())),
                Action::make('renewQr')->label(__('Renew QR code'))->icon('lucide-refresh-cw')->color('warning')
                    ->visible(fn (): bool => static::allowed('qr'))
                    ->requiresConfirmation()->modalDescription(__('Printed codes for this table stop working.'))
                    ->action(function (DiningTable $record): void {
                        TableQr::renew($record);
                        Notification::make()->success()->title(__('New QR code ready to print'))->send();
                    }),
                Action::make('status')->label(__('Change status'))->icon('lucide-circle-dot')
                    ->visible(fn (): bool => static::allowed('update'))
                    ->schema([Select::make('status')->label(__('Status'))->options(static::statuses())->required()->native()])
                    ->fillForm(fn (DiningTable $record): array => ['status' => $record->status->value])
                    ->action(fn (DiningTable $record, array $data) => $record->forceFill(['status' => $data['status']])->save()),
                Action::make('block')->label(__('Block'))->icon('lucide-calendar-x')
                    ->visible(fn (): bool => static::allowed('block'))
                    ->schema([
                        DateTimePicker::make('starts_at')->label(__('From'))->seconds(false)->required()->default(now()),
                        DateTimePicker::make('ends_at')->label(__('Until'))->seconds(false)->required()->after('starts_at'),
                        TextInput::make('reason')->label(__('Reason'))->maxLength(160),
                    ])
                    ->action(function (DiningTable $record, array $data): void {
                        TableBlock::query()->create(['dining_table_id' => $record->id, ...$data, 'created_by_id' => auth()->id()]);
                        Notification::make()->success()->title(__('Table blocked'))->send();
                    }),
                EditAction::make()->visible(fn (): bool => static::allowed('update')),
                DeleteAction::make()->visible(fn (): bool => static::allowed('delete')),
            ])]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageTables::route('/')];
    }
}
