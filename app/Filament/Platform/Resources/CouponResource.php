<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources;

use App\Filament\Platform\PlatformResource;
use App\Models\Plan;
use App\Models\PlatformCoupon;
use App\Support\Money\Money;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/** Subscription coupons (not restaurant food coupons). Created at Stripe on first use. */
class CouponResource extends PlatformResource
{
    protected static ?string $model = PlatformCoupon::class;

    protected static string $permissionModule = 'coupons';

    protected static array $permissionAbilities = ['view_any'];

    protected static array $abilityMap = ['create' => 'coupons.manage', 'update' => 'coupons.manage', 'delete' => 'coupons.manage'];

    protected static string|BackedEnum|null $navigationIcon = 'lucide-ticket-percent';

    protected static string|UnitEnum|null $navigationGroup = 'Billing';

    protected static ?int $navigationSort = 40;

    protected static ?string $slug = 'coupons';

    public static function getModelLabel(): string
    {
        return __('coupon');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Coupons');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('code')->label(__('Code'))->required()->alphaDash()->maxLength(32)->unique(ignoreRecord: true)->disabledOn('edit'),
            TextInput::make('name')->label(__('Internal name'))->required()->maxLength(120),
            Radio::make('type')->label(__('Discount'))->options(['percent' => __('Percentage'), 'amount' => __('Fixed amount')])->default('percent')->required()->live()->disabledOn('edit'),
            TextInput::make('percent')->label(__('Percent off'))->numeric()->minValue(1)->maxValue(100)->suffix('%')
                ->visible(fn (Get $get): bool => $get('type') === 'percent')->required(fn (Get $get): bool => $get('type') === 'percent')->disabledOn('edit'),
            Select::make('currency_code')->label(__('Currency'))->options(['USD' => 'USD', 'AUD' => 'AUD'])
                ->visible(fn (Get $get): bool => $get('type') === 'amount')->required(fn (Get $get): bool => $get('type') === 'amount')->disabledOn('edit'),
            TextInput::make('amount_minor')->label(__('Amount off'))->numeric()->minValue(0.01)
                ->visible(fn (Get $get): bool => $get('type') === 'amount')->required(fn (Get $get): bool => $get('type') === 'amount')->disabledOn('edit')
                ->formatStateUsing(fn ($state, Get $get): ?string => $state === null ? null : (new Money((int) $state, (string) ($get('currency_code') ?: 'USD')))->toDecimal())
                ->dehydrateStateUsing(fn ($state, Get $get): ?int => $state === null || $state === '' ? null : Money::fromDecimal((string) $state, (string) ($get('currency_code') ?: 'USD'))->minor),
            Radio::make('duration')->label(__('Applies to'))->required()->default('once')->live()->disabledOn('edit')
                ->options(['once' => __('First payment'), 'repeating' => __('A number of months'), 'forever' => __('Every payment')])
                ->helperText(__('PayPal supports only "Every payment".')),
            TextInput::make('duration_months')->label(__('Months'))->numeric()->minValue(1)->maxValue(36)->disabledOn('edit')
                ->visible(fn (Get $get): bool => $get('duration') === 'repeating')->required(fn (Get $get): bool => $get('duration') === 'repeating'),
            Select::make('plan_ids')->label(__('Plans'))->multiple()->placeholder(__('Every plan'))
                ->options(fn (): array => Plan::query()->orderBy('sort')->pluck('name', 'id')->all()),
            TextInput::make('max_redemptions')->label(__('Uses allowed'))->numeric()->minValue(1)->placeholder(__('No limit')),
            DateTimePicker::make('starts_at')->label(__('Starts')),
            DateTimePicker::make('ends_at')->label(__('Ends'))->after('starts_at'),
            Toggle::make('is_active')->label(__('Active'))->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('code')->label(__('Code'))->searchable()->copyable()->weight('bold'),
                TextColumn::make('name')->label(__('Name'))->toggleable(),
                TextColumn::make('label')->label(__('Discount'))->state(fn (PlatformCoupon $record): string => $record->label()),
                TextColumn::make('redeemed_count')->label(__('Used'))
                    ->formatStateUsing(fn (PlatformCoupon $record): string => $record->redeemed_count.($record->max_redemptions ? ' / '.$record->max_redemptions : '')),
                TextColumn::make('ends_at')->label(__('Ends'))->date()->placeholder('—'),
                IconColumn::make('is_active')->label(__('Active'))->boolean(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => CouponResource\ManageCoupons::route('/')];
    }
}
