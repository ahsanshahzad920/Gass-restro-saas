<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Enums\ReasonType;
use App\Filament\Restaurant\Concerns\Translatable;
use App\Filament\Restaurant\Resources\ReasonResource\ManageReasons;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\Reason;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use UnitEnum;

/** Reason codes for voids, refunds, discounts, cash movements and stock changes. */
class ReasonResource extends RestaurantResource
{
    protected static ?string $model = Reason::class;

    protected static string $permission = 'reasons';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-message-square-warning';

    protected static string|UnitEnum|null $navigationGroup = 'Team & Settings';

    protected static ?int $navigationSort = 190;

    public static function getModelLabel(): string
    {
        return __('reason');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Reasons');
    }

    /** @return array<string, string> */
    public static function types(): array
    {
        return [
            ReasonType::Cancel->value => __('Void or cancel'), ReasonType::Refund->value => __('Refund'), ReasonType::Void->value => __('Void item'),
            ReasonType::DiscountOverride->value => __('Discount'), ReasonType::CashMovement->value => __('Cash in or out'), ReasonType::StockAdjustment->value => __('Stock change'),
        ];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('type')->label(__('Used for'))->options(static::types())->required()->native(),
            Toggle::make('is_active')->label(__('Active'))->default(true),
            Translatable::fields('label', 'Reason'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->reorderable('sort')
            ->defaultSort('sort')
            ->columns([
                TextColumn::make('label')->label(__('Reason'))->searchable(),
                TextColumn::make('type')->label(__('Used for'))->badge()->color('gray')->formatStateUsing(fn (ReasonType $state): string => static::types()[$state->value]),
                ToggleColumn::make('is_active')->label(__('Active'))->disabled(fn (): bool => ! static::allowed('update')),
            ])
            ->filters([SelectFilter::make('type')->label(__('Used for'))->options(static::types()), TrashedFilter::make()])
            ->recordActions([
                EditAction::make()->mutateRecordDataUsing(fn (array $data, Reason $record): array => Translatable::fill($data, $record, ['label']))
                    ->mutateDataUsing(fn (array $data): array => Translatable::clean($data, ['label'])),
                DeleteAction::make(),
                RestoreAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageReasons::route('/')];
    }
}
