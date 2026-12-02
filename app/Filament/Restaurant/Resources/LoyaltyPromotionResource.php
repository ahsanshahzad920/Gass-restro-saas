<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Filament\Restaurant\Resources\LoyaltyPromotionResource\ManageLoyaltyPromotionResource;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\LoyaltyPromotion;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use UnitEnum;

class LoyaltyPromotionResource extends RestaurantResource
{
    protected static ?string $model = LoyaltyPromotion::class;

    protected static string $permission = 'loyalty';

    protected static ?string $module = 'growth';

    protected static ?string $slug = 'loyalty-promotions';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-sparkles';

    protected static string|UnitEnum|null $navigationGroup = 'Customers & Marketing';

    protected static ?int $navigationSort = 90;

    public static function getModelLabel(): string
    {
        return __('promotion');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Promotions');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('loyalty_program_id')->label(__('Program'))->relationship('program', 'name')->required()->native(),
            TextInput::make('name')->label(__('Name'))->required()->maxLength(96),
            Select::make('type')->label(__('Type'))->native()->required()->live()->options(['bonus_points' => __('Bonus points per order'), 'multiplier' => __('Points multiplier'), 'category_boost' => __('Category boost'), 'new_member' => __('New member bonus')]),
            TextInput::make('value')->label(fn (Get $get): string => in_array($get('type'), ['multiplier', 'category_boost'], true) ? __('Multiply by') : __('Points'))->numeric()->minValue(0)->required(),
            Select::make('menu_category_id')->label(__('Category'))->relationship('category', 'name')->native()->visible(fn (Get $get): bool => $get('type') === 'category_boost'),
            DateTimePicker::make('starts_at')->label(__('Starts'))->seconds(false),
            DateTimePicker::make('ends_at')->label(__('Ends'))->seconds(false)->after('starts_at'),
            Toggle::make('is_active')->label(__('Active'))->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label(__('Promotion'))->searchable(),
                TextColumn::make('type')->label(__('Type'))->badge()->formatStateUsing(fn (string $state): string => ['bonus_points' => __('Bonus points'), 'multiplier' => __('Multiplier'), 'category_boost' => __('Category boost'), 'new_member' => __('New member')][$state] ?? $state),
                TextColumn::make('value')->label(__('Value')),
                TextColumn::make('starts_at')->label(__('Starts'))->dateTime()->placeholder('—'),
                TextColumn::make('ends_at')->label(__('Ends'))->dateTime()->placeholder(__('No end')),
                ToggleColumn::make('is_active')->label(__('Active')),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageLoyaltyPromotionResource::route('/')];
    }
}
