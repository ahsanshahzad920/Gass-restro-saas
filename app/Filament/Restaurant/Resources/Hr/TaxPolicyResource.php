<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\Hr;

use App\Filament\Restaurant\Resources\Hr\TaxPolicyResource\ManageTaxPolicies;
use App\Models\Hr\TaxPolicy;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class TaxPolicyResource extends HrResource
{
    protected static ?string $model = TaxPolicy::class;

    protected static string $permission = 'hrms.payroll';

    /** @var array<string, string> */
    protected static array $abilities = ['viewAny' => 'manage_setup', 'view' => 'manage_setup', 'create' => 'manage_setup', 'update' => 'manage_setup', 'delete' => 'manage_setup', 'restore' => 'manage_setup', 'export' => 'manage_setup'];

    protected static string|BackedEnum|null $navigationIcon = 'lucide-receipt';

    protected static ?int $navigationSort = 53;

    public static function getModelLabel(): string
    {
        return __('tax policy');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Tax policies');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Placeholder::make('note')->label('')->content(__('Tax is country-agnostic: set the brackets to match local law, and always verify payroll against it.'))->columnSpanFull(),
            TextInput::make('name')->label(__('Name'))->required()->maxLength(96),
            Select::make('branch_id')->label(__('Branch'))->native()->relationship('branch', 'name')->placeholder(__('All branches')),
            Select::make('mode')->label(__('Applied'))->native()->default('monthly')->options(['monthly' => __('Per month'), 'annual' => __('Per year')]),
            TextInput::make('rounding_minor')->label(__('Round tax to (minor units)'))->integer()->minValue(0)->default(0),
            Repeater::make('brackets')->label(__('Brackets (minor units)'))->columnSpanFull()->columns(3)->defaultItems(1)->schema([
                TextInput::make('from_minor')->label(__('From'))->numeric()->minValue(0)->required()->default(0),
                TextInput::make('to_minor')->label(__('To (empty = no upper limit)'))->numeric()->minValue(0),
                TextInput::make('rate')->label(__('Rate %'))->numeric()->minValue(0)->maxValue(100)->required(),
            ]),
            DatePicker::make('effective_from')->label(__('Effective from'))->native(false),
            DatePicker::make('effective_to')->label(__('Effective to'))->native(false),
            Toggle::make('is_active')->label(__('Active'))->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('branch'))
            ->columns([
                TextColumn::make('name')->label(__('Name'))->searchable(),
                TextColumn::make('branch.name')->label(__('Branch'))->badge()->color('gray')->placeholder(__('All')),
                TextColumn::make('mode')->label(__('Mode'))->badge(),
                TextColumn::make('brackets')->label(__('Brackets'))->formatStateUsing(fn ($state): int => is_array($state) ? count($state) : 0),
                IconColumn::make('is_active')->label(__('Active'))->boolean(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageTaxPolicies::route('/')];
    }
}
