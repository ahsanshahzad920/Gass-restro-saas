<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Filament\Restaurant\Concerns\Money;
use App\Filament\Restaurant\Resources\CashMovementResource\ManageCashMovements;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\CashMovement;
use BackedEnum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/** Cash put in or taken out. Recorded from the register screen or the POS. */
class CashMovementResource extends RestaurantResource
{
    protected static ?string $model = CashMovement::class;

    protected static string $permission = 'registers';

    protected static ?string $module = 'pos';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-arrow-left-right';

    protected static string|UnitEnum|null $navigationGroup = 'Operations';

    protected static ?int $navigationSort = 22;

    public static function getModelLabel(): string
    {
        return __('cash movement');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Cash movements');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['reason', 'user', 'posSession.branch']))
            ->columns([
                TextColumn::make('created_at')->label(__('When'))->dateTime(),
                TextColumn::make('type')->label(__('Direction'))->badge()->formatStateUsing(fn (string $state): string => $state === 'in' ? __('In') : __('Out'))
                    ->color(fn (string $state): string => $state === 'in' ? 'success' : 'warning'),
                Money::column('amount_minor', 'Amount'),
                TextColumn::make('reason.label')->label(__('Reason'))->placeholder('—'),
                TextColumn::make('note')->label(__('Note'))->placeholder('—')->limit(40),
                TextColumn::make('user.name')->label(__('By')),
                TextColumn::make('posSession.branch.name')->label(__('Branch'))->toggleable(),
            ])
            ->filters([SelectFilter::make('type')->label(__('Direction'))->options(['in' => __('In'), 'out' => __('Out')])]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageCashMovements::route('/')];
    }
}
