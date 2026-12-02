<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Filament\Restaurant\Resources\LoyaltyGiftResource\ManageLoyaltyGiftResource;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\LoyaltyGift;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class LoyaltyGiftResource extends RestaurantResource
{
    protected static ?string $model = LoyaltyGift::class;

    protected static string $permission = 'loyalty';

    protected static ?string $module = 'growth';

    protected static ?string $slug = 'loyalty-gifts';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-package-open';

    protected static string|UnitEnum|null $navigationGroup = 'Customers & Marketing';

    protected static ?int $navigationSort = 80;

    public static function getModelLabel(): string
    {
        return __('gift');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Gifts');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([

        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['customer', 'reward', 'order']))
            ->columns([
                TextColumn::make('customer.name')->label(__('Customer'))->searchable(),
                TextColumn::make('reward.name')->label(__('Reward')),
                TextColumn::make('status')->label(__('Status'))->badge()->formatStateUsing(fn (string $state): string => ['available' => __('Available'), 'used' => __('Used'), 'expired' => __('Expired')][$state] ?? $state)
                    ->color(fn (string $state): string => ['available' => 'success', 'expired' => 'danger'][$state] ?? 'gray'),
                TextColumn::make('points_spent')->label(__('Points spent'))->numeric(),
                TextColumn::make('code')->label(__('Code'))->placeholder('—')->copyable(),
                TextColumn::make('valid_until')->label(__('Valid until'))->dateTime()->placeholder(__('No end')),
                TextColumn::make('used_at')->label(__('Used at'))->dateTime()->placeholder('—')->description(fn (LoyaltyGift $g): ?string => $g->order?->reference),
            ])
            ->filters([SelectFilter::make('status')->label(__('Status'))->options(['available' => __('Available'), 'used' => __('Used'), 'expired' => __('Expired')])])
            ->recordActions([]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageLoyaltyGiftResource::route('/')];
    }
}
