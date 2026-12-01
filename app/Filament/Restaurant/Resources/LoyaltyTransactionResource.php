<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Filament\Restaurant\Resources\LoyaltyTransactionResource\ManageLoyaltyTransactions;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\LoyaltyTransaction;
use BackedEnum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/** The points ledger. Points change through orders, rewards, expiry and the customer screen. */
class LoyaltyTransactionResource extends RestaurantResource
{
    protected static ?string $model = LoyaltyTransaction::class;

    protected static string $permission = 'loyalty';

    protected static ?string $module = 'growth';

    protected static ?string $slug = 'loyalty-transactions';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-list-ordered';

    protected static string|UnitEnum|null $navigationGroup = 'Customers & Growth';

    protected static ?int $navigationSort = 6;

    public static function getModelLabel(): string
    {
        return __('points transaction');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Points transactions');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        $types = ['earn' => __('Earned'), 'redeem' => __('Spent'), 'expire' => __('Expired'), 'adjust' => __('Adjusted')];

        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['customer', 'order']))
            ->columns([
                TextColumn::make('created_at')->label(__('When'))->dateTime(),
                TextColumn::make('customer.name')->label(__('Customer'))->searchable(),
                TextColumn::make('type')->label(__('What'))->badge()->formatStateUsing(fn (string $state): string => $types[$state] ?? $state),
                TextColumn::make('points')->label(__('Points'))->numeric()->color(fn (int $state): string => $state < 0 ? 'danger' : 'success'),
                TextColumn::make('order.reference')->label(__('Order'))->placeholder('—'),
                TextColumn::make('note')->label(__('Note'))->placeholder('—'),
                TextColumn::make('expires_at')->label(__('Expires'))->date()->placeholder('—'),
            ])
            ->filters([SelectFilter::make('type')->label(__('What'))->options($types)]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageLoyaltyTransactions::route('/')];
    }
}
