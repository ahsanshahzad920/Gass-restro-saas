<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\Hr;

use App\Filament\Restaurant\Resources\Hr\GratuityPolicyResource\ManageGratuityPolicies;
use App\Models\Hr\Designation;
use App\Models\Hr\GratuityPolicy;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class GratuityPolicyResource extends HrResource
{
    protected static ?string $model = GratuityPolicy::class;

    protected static string $permission = 'hrms.gratuity';

    /** @var array<string, string> */
    protected static array $abilities = ['viewAny' => 'manage', 'view' => 'manage', 'create' => 'manage', 'update' => 'manage', 'delete' => 'manage', 'restore' => 'manage', 'export' => 'manage'];

    protected static string|BackedEnum|null $navigationIcon = 'lucide-coins';

    protected static ?int $navigationSort = 60;

    public static function getModelLabel(): string
    {
        return __('gratuity policy');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Gratuity policies');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label(__('Name'))->required()->maxLength(96),
            Select::make('branch_id')->label(__('Branch'))->native()->relationship('branch', 'name')->placeholder(__('All branches')),
            Select::make('pool_by')->label(__('Pool'))->native()->default('branch')->options(['branch' => __('By branch'), 'shift' => __('By shift')]),
            Select::make('split_by')->label(__('Split'))->native()->default('hours')->live()->options(['hours' => __('By hours worked'), 'points' => __('By points per role')]),
            CheckboxList::make('excluded_roles')->label(__('Exclude these roles'))->columns(3)->columnSpanFull()
                ->options(['owner' => __('Owner'), 'manager' => __('Manager'), 'accountant' => __('Accountant'), 'cashier' => __('Cashier'), 'waiter' => __('Waiter'), 'kitchen' => __('Kitchen')]),
            Repeater::make('points_by_designation')->label(__('Points per designation'))->columnSpanFull()->columns(2)->defaultItems(0)
                ->visible(fn (Get $get): bool => $get('split_by') === 'points')->schema([
                    Select::make('designation_id')->label(__('Designation'))->native()->options(fn (): array => Designation::query()->pluck('name', 'id')->all()),
                    TextInput::make('points')->label(__('Points'))->numeric()->minValue(0),
                ]),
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
                TextColumn::make('split_by')->label(__('Split'))->badge(),
                IconColumn::make('is_active')->label(__('Active'))->boolean(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageGratuityPolicies::route('/')];
    }
}
