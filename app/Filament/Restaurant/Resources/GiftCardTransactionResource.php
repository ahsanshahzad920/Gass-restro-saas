<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Filament\Restaurant\Concerns\Money;
use App\Filament\Restaurant\Resources\GiftCardTransactionResource\ManageGiftCardTransactions;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\GiftCardTransaction;
use BackedEnum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class GiftCardTransactionResource extends RestaurantResource
{
    protected static ?string $model = GiftCardTransaction::class;

    protected static string $permission = 'giftcards';

    protected static ?string $module = 'growth';

    protected static ?string $slug = 'gift-card-transactions';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-list';

    protected static string|UnitEnum|null $navigationGroup = 'Customers & Marketing';

    protected static ?int $navigationSort = 130;

    public static function getModelLabel(): string
    {
        return __('gift card transaction');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Gift card transactions');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        $types = ['issue' => __('Issued'), 'redeem' => __('Spent'), 'refund' => __('Refunded'), 'adjust' => __('Adjusted')];

        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['giftCard', 'order', 'user']))
            ->columns([
                TextColumn::make('created_at')->label(__('When'))->dateTime(),
                TextColumn::make('giftCard.code')->label(__('Card'))->searchable()->fontFamily('mono'),
                TextColumn::make('type')->label(__('What'))->badge()->formatStateUsing(fn (string $state): string => $types[$state] ?? $state),
                Money::column('amount_minor', 'Change'),
                Money::column('balance_after', 'Balance'),
                TextColumn::make('order.reference')->label(__('Order'))->placeholder('—'),
                TextColumn::make('note')->label(__('Note'))->placeholder('—'),
            ])
            ->filters([SelectFilter::make('type')->label(__('What'))->options($types)]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageGiftCardTransactions::route('/')];
    }
}
