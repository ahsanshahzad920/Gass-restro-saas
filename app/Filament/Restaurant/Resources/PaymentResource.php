<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Enums\PaymentStatus;
use App\Filament\Restaurant\Concerns\Money;
use App\Filament\Restaurant\Resources\PaymentResource\ManagePayments;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\OrderPayment;
use BackedEnum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class PaymentResource extends RestaurantResource
{
    protected static ?string $model = OrderPayment::class;

    protected static string $permission = 'payments';

    protected static ?string $module = 'orders';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-credit-card';

    protected static string|UnitEnum|null $navigationGroup = 'Operations';

    protected static ?int $navigationSort = 2;

    public static function getModelLabel(): string
    {
        return __('payment');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Payments');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    /** @return array<string, string> */
    public static function methods(): array
    {
        return ['cash' => __('Cash'), 'card' => __('Card'), 'gift_card' => __('Gift card'), 'online' => __('Online')];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('paid_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['order.branch'])->withSum('refunds', 'amount_minor'))
            ->columns([
                TextColumn::make('order.reference')->label(__('Order'))->searchable(),
                TextColumn::make('method')->label(__('Method'))->badge()->color('gray')->formatStateUsing(fn (string $state): string => static::methods()[$state] ?? $state),
                TextColumn::make('status')->label(__('Status'))->badge()->formatStateUsing(fn (PaymentStatus $state): string => __(ucfirst(str_replace('_', ' ', $state->value)))),
                Money::column('amount_minor', 'Amount'),
                Money::column('tendered_minor', 'Tendered')->toggleable(),
                Money::column('refunds_sum_amount_minor', 'Refunded'),
                TextColumn::make('order.branch.name')->label(__('Branch'))->toggleable(),
                TextColumn::make('paid_at')->label(__('Paid'))->dateTime()->sortable(),
            ])
            ->filters([
                SelectFilter::make('method')->label(__('Method'))->options(static::methods()),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManagePayments::route('/')];
    }
}
