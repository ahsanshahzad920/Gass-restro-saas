<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Filament\Restaurant\Resources\ZoneResource\ManageZones;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\DiningArea;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/** Zones (stored as dining areas) group tables inside a floor: window, bar, patio. */
class ZoneResource extends RestaurantResource
{
    protected static ?string $model = DiningArea::class;

    protected static string $permission = 'floors';

    protected static ?string $module = 'floors';

    protected static ?string $slug = 'zones';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-square-dashed';

    protected static string|UnitEnum|null $navigationGroup = 'Floor';

    protected static ?int $navigationSort = 20;

    public static function getModelLabel(): string
    {
        return __('zone');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Zones');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            FloorResource::branchField()->live(),
            Select::make('floor_id')->label(__('Floor'))->native()
                ->relationship('floor', 'name', fn ($query, Get $get) => $query->where('branch_id', $get('branch_id'))),
            TextInput::make('name')->label(__('Name'))->required()->maxLength(64)->placeholder(__('Window, bar, patio…')),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->reorderable('sort')
            ->defaultSort('sort')
            ->modifyQueryUsing(fn ($query) => $query->with(['branch', 'floor'])->withCount('tables'))
            ->columns([
                TextColumn::make('name')->label(__('Name'))->searchable(),
                TextColumn::make('floor.name')->label(__('Floor'))->placeholder('—'),
                TextColumn::make('branch.name')->label(__('Branch'))->badge()->color('gray'),
                TextColumn::make('tables_count')->label(__('Tables'))->numeric(),
            ])
            ->filters([SelectFilter::make('branch_id')->label(__('Branch'))->relationship('branch', 'name')])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageZones::route('/')];
    }
}
