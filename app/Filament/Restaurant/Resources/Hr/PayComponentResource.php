<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\Hr;

use App\Filament\Restaurant\Concerns\Money;
use App\Filament\Restaurant\Resources\Hr\PayComponentResource\ManagePayComponents;
use App\Models\Hr\PayComponent;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PayComponentResource extends HrResource
{
    protected static ?string $model = PayComponent::class;

    protected static string $permission = 'hrms.payroll';

    /** @var array<string, string> */
    protected static array $abilities = ['viewAny' => 'manage_setup', 'view' => 'manage_setup', 'create' => 'manage_setup', 'update' => 'manage_setup', 'delete' => 'manage_setup', 'restore' => 'manage_setup', 'export' => 'manage_setup'];

    protected static string|BackedEnum|null $navigationIcon = 'lucide-puzzle';

    protected static ?int $navigationSort = 50;

    public static function getModelLabel(): string
    {
        return __('pay component');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Pay components');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('code')->label(__('Code'))->required()->maxLength(24),
            TextInput::make('name')->label(__('Name'))->required()->maxLength(96),
            Select::make('type')->label(__('Type'))->native()->required()->default('earning')
                ->options(['earning' => __('Earning'), 'deduction' => __('Deduction'), 'employer' => __('Employer contribution')]),
            Select::make('tax_effect')->label(__('Tax effect'))->native()->default('taxable')
                ->options(['taxable' => __('Taxable'), 'pre_tax' => __('Pre-tax (reduces taxable)'), 'not_applicable' => __('Not applicable')]),
            Select::make('calculation')->label(__('Calculation'))->native()->required()->default('fixed')->live()
                ->options(['fixed' => __('Fixed amount'), 'percent_of_base' => __('% of base'), 'per_hour' => __('Per hour worked'), 'overtime' => __('Overtime (× rate)'), 'from_tips' => __('From tips/gratuity')]),
            Money::field('amount_minor', 'Amount')->visible(fn (Get $get): bool => in_array($get('calculation'), ['fixed', 'per_hour'], true))
                ->dehydrateStateUsing(fn ($state): int => $state === null || $state === '' ? 0 : Money::toMinor($state)),
            TextInput::make('rate')->label(__('Rate (% or multiplier)'))->numeric()->minValue(0)->visible(fn (Get $get): bool => in_array($get('calculation'), ['percent_of_base', 'overtime'], true)),
            TextInput::make('sort')->label(__('Order'))->integer()->default(0),
            Toggle::make('affects_net')->label(__('Affects net pay'))->default(true),
            Toggle::make('is_active')->label(__('Active'))->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('sort')->columns([
            TextColumn::make('code')->label(__('Code'))->badge(),
            TextColumn::make('name')->label(__('Name'))->searchable(),
            TextColumn::make('type')->label(__('Type'))->badge(),
            TextColumn::make('calculation')->label(__('Calculation'))->badge()->color('gray'),
            IconColumn::make('is_active')->label(__('Active'))->boolean(),
        ])->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManagePayComponents::route('/')];
    }
}
