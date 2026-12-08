<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Filament\Restaurant\Resources\TaxResource\ManageTaxes;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\Tax;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use UnitEnum;

/** Orders keep a copy of each tax's name and rate, so editing a tax never changes past orders. */
class TaxResource extends RestaurantResource
{
    protected static ?string $model = Tax::class;

    protected static string $permission = 'taxes';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-percent';

    protected static string|UnitEnum|null $navigationGroup = 'Team & Settings';

    protected static ?int $navigationSort = 180;

    public static function getModelLabel(): string
    {
        return __('tax');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Taxes');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label(__('Name'))->required()->maxLength(60)->placeholder('GST'),
            TextInput::make('rate')->label(__('Rate'))->numeric()->required()->minValue(0)->maxValue(100)->step('0.0001')->suffix('%'),
            Toggle::make('is_inclusive')->label(__('Included in menu prices'))->default(fn (): bool => \App\Models\Tax::inclusiveByDefault(tenant()?->country_code))
                ->helperText(__('On for Australian GST. Off when tax is added at the till.')),
            Toggle::make('is_default')->label(__('Apply to new menu items')),
            Toggle::make('is_active')->label(__('Active'))->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label(__('Name'))->searchable(),
                TextColumn::make('rate')->label(__('Rate'))->formatStateUsing(fn (string $state): string => rtrim(rtrim($state, '0'), '.').'%'),
                IconColumn::make('is_inclusive')->label(__('In price'))->boolean(),
                IconColumn::make('is_default')->label(__('Default'))->boolean(),
                IconColumn::make('is_active')->label(__('Active'))->boolean(),
            ])
            ->filters([TrashedFilter::make()])
            ->recordActions([
                EditAction::make()->modalDescription(__('Past orders keep the rate they were charged.')),
                DeleteAction::make(),
                RestoreAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageTaxes::route('/')];
    }
}
