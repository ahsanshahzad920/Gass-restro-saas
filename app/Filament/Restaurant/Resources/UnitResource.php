<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Filament\Restaurant\Resources\UnitResource\ManageUnits;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\Unit;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class UnitResource extends RestaurantResource
{
    protected static ?string $model = Unit::class;

    protected static string $permission = 'units';

    protected static ?string $module = 'inventory';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-ruler';

    protected static string|UnitEnum|null $navigationGroup = 'Inventory';

    protected static ?int $navigationSort = 80;

    public static function getModelLabel(): string
    {
        return __('unit');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Units');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label(__('Name'))->required()->maxLength(32)->placeholder(__('Kilogram')),
            TextInput::make('symbol')->label(__('Symbol'))->required()->maxLength(12)->placeholder('kg'),
            Select::make('base_unit_id')->label(__('Converts to'))->native()->live()
                ->relationship('baseUnit', 'name', fn (Builder $query) => $query->whereNull('base_unit_id'))
                ->placeholder(__('Nothing, this is a base unit')),
            TextInput::make('factor')->label(fn (Get $get): string => __('How many of that unit'))->numeric()->minValue(0.000001)->default(1)
                ->visible(fn (Get $get): bool => filled($get('base_unit_id')))->helperText(__('1 kg = 1000 g, so a kilogram has 1000 here.')),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('baseUnit'))
            ->columns([
                TextColumn::make('name')->label(__('Name'))->searchable(),
                TextColumn::make('symbol')->label(__('Symbol')),
                TextColumn::make('conversion')->label(__('Conversion'))
                    ->state(fn (Unit $u): string => $u->baseUnit ? '1 '.$u->symbol.' = '.rtrim(rtrim((string) $u->factor, '0'), '.').' '.$u->baseUnit->symbol : '—'),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageUnits::route('/')];
    }
}
