<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Filament\Restaurant\Concerns\Money;
use App\Filament\Restaurant\Resources\LoyaltyRewardResource\ManageLoyaltyRewardResource;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\LoyaltyReward;
use App\Models\MenuItem;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class LoyaltyRewardResource extends RestaurantResource
{
    protected static ?string $model = LoyaltyReward::class;

    protected static string $permission = 'loyalty';

    protected static ?string $module = 'growth';

    protected static ?string $slug = 'loyalty-rewards';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-gift';

    protected static string|UnitEnum|null $navigationGroup = 'Customers & Marketing';

    protected static ?int $navigationSort = 70;

    public static function getModelLabel(): string
    {
        return __('reward');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Rewards');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('loyalty_program_id')->label(__('Program'))->relationship('program', 'name')->required()->native(),
            TextInput::make('name')->label(__('Reward'))->required()->maxLength(96),
            Select::make('type')->label(__('Type'))->native()->required()->live()->options(['free_item' => __('Free dish'), 'amount' => __('Amount off'), 'percent' => __('Percent off'), 'voucher_code' => __('Voucher code'), 'tier_upgrade' => __('Tier upgrade')]),
            TextInput::make('points_cost')->label(__('Points'))->integer()->minValue(1)->required(),
            Money::field('value', 'Amount')->visible(fn (Get $get): bool => in_array($get('type'), ['amount', 'voucher_code'], true)),
            TextInput::make('value')->label(__('Percent'))->integer()->minValue(1)->maxValue(100)->visible(fn (Get $get): bool => $get('type') === 'percent'),
            Select::make('menu_item_id')->label(__('Dish'))->searchable()->visible(fn (Get $get): bool => $get('type') === 'free_item')
                ->options(fn (): array => MenuItem::query()->orderBy('search_name')->get()->mapWithKeys(fn ($m) => [$m->id => $m->name])->all()),
            Select::make('target_tier_id')->label(__('Upgrade to'))->relationship('targetTier', 'name')->native()->visible(fn (Get $get): bool => $get('type') === 'tier_upgrade'),
            Select::make('min_tier_id')->label(__('Only for tier and above'))->relationship('minTier', 'name')->native(),
            TextInput::make('validity_days')->label(__('Usable for (days)'))->integer()->minValue(1)->helperText(__('Empty means the gift never expires.')),
            Toggle::make('is_active')->label(__('Active'))->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['program', 'minTier']))
            ->columns([
                TextColumn::make('name')->label(__('Reward'))->searchable(),
                TextColumn::make('type')->label(__('Type'))->badge()->formatStateUsing(fn (string $state): string => ['free_item' => __('Free dish'), 'amount' => __('Amount off'), 'percent' => __('Percent off'), 'voucher_code' => __('Voucher code'), 'tier_upgrade' => __('Tier upgrade')][$state] ?? $state),
                TextColumn::make('points_cost')->label(__('Points'))->numeric(),
                TextColumn::make('minTier.name')->label(__('Tier'))->placeholder(__('Everyone')),
                TextColumn::make('validity_days')->label(__('Usable for'))->formatStateUsing(fn ($state): string => $state ? __(':n days', ['n' => $state]) : '—')->placeholder('—'),
                ToggleColumn::make('is_active')->label(__('Active')),
            ])
            ->filters([SelectFilter::make('type')->label(__('Type'))->options(['free_item' => __('Free dish'), 'amount' => __('Amount off'), 'percent' => __('Percent off'), 'voucher_code' => __('Voucher code'), 'tier_upgrade' => __('Tier upgrade')])])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageLoyaltyRewardResource::route('/')];
    }
}
