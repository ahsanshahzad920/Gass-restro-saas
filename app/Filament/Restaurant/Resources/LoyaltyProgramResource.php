<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Filament\Restaurant\Resources\LoyaltyProgramResource\ManageLoyaltyPrograms;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\LoyaltyProgram;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use UnitEnum;

/** How points are earned (rate, expiry), the tiers, and the rewards points can buy. The first active program is used. */
class LoyaltyProgramResource extends RestaurantResource
{
    protected static ?string $model = LoyaltyProgram::class;

    protected static string $permission = 'loyalty';

    protected static ?string $module = 'growth';

    protected static ?string $slug = 'loyalty';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-award';

    protected static string|UnitEnum|null $navigationGroup = 'Customers & Marketing';

    protected static ?int $navigationSort = 50;

    public static function getModelLabel(): string
    {
        return __('loyalty program');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Programs');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Program'))->columns(4)->schema([
                TextInput::make('name')->label(__('Name'))->required()->maxLength(96),
                TextInput::make('points_per_unit')->label(__('Points per :cur 1 spent', ['cur' => tenant()->currency_code ?? '']))->numeric()->minValue(0)->default(1)->required(),
                TextInput::make('expiry_days')->label(__('Points expire after (days)'))->integer()->minValue(1)->helperText(__('Empty means never.')),
                Toggle::make('is_active')->label(__('Active'))->default(true),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->withCount(['tiers', 'rewards']))
            ->columns([
                TextColumn::make('name')->label(__('Program')),
                TextColumn::make('points_per_unit')->label(__('Points per unit')),
                TextColumn::make('expiry_days')->label(__('Expiry'))->formatStateUsing(fn ($state): string => $state ? __(':n days', ['n' => $state]) : __('Never'))->placeholder(__('Never')),
                TextColumn::make('tiers_count')->label(__('Tiers'))->numeric(),
                TextColumn::make('rewards_count')->label(__('Rewards'))->numeric(),
                ToggleColumn::make('is_active')->label(__('Active'))->disabled(fn (): bool => ! static::allowed('update')),
            ])
            ->recordActions([EditAction::make()->slideOver(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageLoyaltyPrograms::route('/')];
    }
}
