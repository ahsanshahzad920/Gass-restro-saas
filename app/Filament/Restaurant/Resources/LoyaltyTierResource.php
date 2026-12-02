<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Filament\Restaurant\Resources\LoyaltyTierResource\ManageLoyaltyTierResource;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\Customer;
use App\Models\LoyaltyTier;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class LoyaltyTierResource extends RestaurantResource
{
    protected static ?string $model = LoyaltyTier::class;

    protected static string $permission = 'loyalty';

    protected static ?string $module = 'growth';

    protected static ?string $slug = 'loyalty-tiers';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-layers';

    protected static string|UnitEnum|null $navigationGroup = 'Customers & Marketing';

    protected static ?int $navigationSort = 60;

    public static function getModelLabel(): string
    {
        return __('tier');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Tiers');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('loyalty_program_id')->label(__('Program'))->relationship('program', 'name')->required()->native(),
            TextInput::make('name')->label(__('Tier'))->required()->maxLength(64),
            TextInput::make('min_points')->label(__('From lifetime points'))->integer()->minValue(0)->required(),
            TextInput::make('multiplier')->label(__('Earns ×'))->numeric()->minValue(1)->default(1)->required(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('min_points')
            ->modifyQueryUsing(fn ($query) => $query->with('program'))
            ->columns([
                TextColumn::make('name')->label(__('Tier')),
                TextColumn::make('min_points')->label(__('From lifetime points'))->numeric(),
                TextColumn::make('multiplier')->label(__('Earns ×')),
                TextColumn::make('members')->label(__('Members'))->state(fn (LoyaltyTier $t): int => Customer::query()->where('loyalty_tier_id', $t->id)->count()),
                TextColumn::make('program.name')->label(__('Program')),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageLoyaltyTierResource::route('/')];
    }
}
