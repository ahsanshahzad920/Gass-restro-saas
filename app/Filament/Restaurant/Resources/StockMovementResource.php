<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Filament\Restaurant\Resources\StockMovementResource\ManageStockMovements;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\StockMovement;
use BackedEnum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/** The stock ledger. Read-only: every change comes from an order, purchase, transfer or stock change. */
class StockMovementResource extends RestaurantResource
{
    protected static ?string $model = StockMovement::class;

    protected static string $permission = 'ingredients';

    protected static ?string $module = 'inventory';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-activity';

    protected static string|UnitEnum|null $navigationGroup = 'Inventory';

    protected static ?int $navigationSort = 40;

    public static function getModelLabel(): string
    {
        return __('stock movement');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Stock movements');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    /** @return array<string, string> */
    public static function types(): array
    {
        return [
            'purchase' => __('Purchase'), 'sale' => __('Sold'), 'sale_reversal' => __('Refund put back'), 'waste' => __('Waste'),
            'adjustment' => __('Correction'), 'count' => __('Stock count'), 'transfer_in' => __('Transfer in'), 'transfer_out' => __('Transfer out'),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['ingredient.unit', 'branch', 'user', 'reason', 'order']))
            ->columns([
                TextColumn::make('created_at')->label(__('When'))->dateTime(),
                TextColumn::make('ingredient.name')->label(__('Ingredient'))->searchable(),
                TextColumn::make('type')->label(__('What'))->badge()->color(fn (string $state): string => in_array($state, ['purchase', 'transfer_in', 'sale_reversal'], true) ? 'success' : 'gray')
                    ->formatStateUsing(fn (string $state): string => static::types()[$state] ?? $state),
                TextColumn::make('quantity')->label(__('Change'))->alignEnd()->formatStateUsing(fn ($state, StockMovement $m): string => ((float) $state > 0 ? '+' : '').rtrim(rtrim((string) $state, '0'), '.').' '.$m->ingredient?->unit?->symbol),
                TextColumn::make('balance_after')->label(__('Balance'))->alignEnd()->formatStateUsing(fn ($state): string => rtrim(rtrim((string) $state, '0'), '.')),
                TextColumn::make('branch.name')->label(__('Branch'))->badge()->color('gray'),
                TextColumn::make('source')->label(__('Source'))->state(fn (StockMovement $m): ?string => $m->order->reference ?? $m->reason->label ?? $m->note)->placeholder('—'),
                TextColumn::make('user.name')->label(__('By'))->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('type')->label(__('What'))->options(static::types()),
                SelectFilter::make('branch_id')->label(__('Branch'))->relationship('branch', 'name'),
                SelectFilter::make('ingredient_id')->label(__('Ingredient'))->relationship('ingredient', 'name')->searchable(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageStockMovements::route('/')];
    }
}
