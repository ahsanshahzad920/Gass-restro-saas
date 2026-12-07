<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Filament\Restaurant\Resources\TableBlockResource\ManageTableBlocks;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\TableBlock;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class TableBlockResource extends RestaurantResource
{
    protected static ?string $model = TableBlock::class;

    protected static string $permission = 'tables';

    protected static ?string $module = 'floors';

    protected static ?string $slug = 'table-blocks';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-calendar-x';

    protected static string|UnitEnum|null $navigationGroup = 'Floor';

    protected static ?int $navigationSort = 50;

    public static function getModelLabel(): string
    {
        return __('table block');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Table blocks');
    }

    public static function canCreate(): bool
    {
        return static::allowed('block');
    }

    public static function canEdit(Model $record): bool
    {
        return static::allowed('block');
    }

    public static function canDelete(Model $record): bool
    {
        return static::allowed('block');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('dining_table_id')->label(__('Table'))->required()->searchable()->preload()
                ->relationship('diningTable', 'name', fn (Builder $query) => $query->with('branch'))
                ->getOptionLabelFromRecordUsing(fn ($record): string => $record->name.' · '.$record->branch?->name),
            TextInput::make('reason')->label(__('Reason'))->maxLength(160),
            DateTimePicker::make('starts_at')->label(__('From'))->seconds(false)->required(),
            DateTimePicker::make('ends_at')->label(__('Until'))->seconds(false)->required()->after('starts_at'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('starts_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['diningTable.branch', 'reservation']))
            ->columns([
                TextColumn::make('diningTable.name')->label(__('Table'))->description(fn (TableBlock $r): ?string => $r->diningTable?->branch?->name),
                TextColumn::make('starts_at')->label(__('From'))->dateTime(),
                TextColumn::make('ends_at')->label(__('Until'))->dateTime(),
                TextColumn::make('reason')->label(__('Reason'))->placeholder(fn (TableBlock $r): string => $r->reservation_id ? __('Booking') : '—'),
            ])
            ->filters([TernaryFilter::make('current')->label(__('Current or upcoming'))->queries(
                true: fn (Builder $q) => $q->where('ends_at', '>=', now()),
                false: fn (Builder $q) => $q->where('ends_at', '<', now()),
            )->default(true)])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageTableBlocks::route('/')];
    }
}
