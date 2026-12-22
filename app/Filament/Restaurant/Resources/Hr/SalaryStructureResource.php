<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\Hr;

use App\Filament\Restaurant\Resources\Hr\SalaryStructureResource\ManageSalaryStructures;
use App\Models\Hr\PayComponent;
use App\Models\Hr\SalaryStructure;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class SalaryStructureResource extends HrResource
{
    protected static ?string $model = SalaryStructure::class;

    protected static string $permission = 'hrms.payroll';

    /** @var array<string, string> */
    protected static array $abilities = ['viewAny' => 'manage_setup', 'view' => 'manage_setup', 'create' => 'manage_setup', 'update' => 'manage_setup', 'delete' => 'manage_setup', 'restore' => 'manage_setup', 'export' => 'manage_setup'];

    protected static string|BackedEnum|null $navigationIcon = 'lucide-layers';

    protected static ?int $navigationSort = 51;

    public static function getModelLabel(): string
    {
        return __('salary structure');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Salary structures');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label(__('Name'))->required()->maxLength(96),
            Toggle::make('is_active')->label(__('Active'))->default(true),
            Repeater::make('components')->label(__('Components'))->columnSpanFull()->columns(3)->defaultItems(0)->schema([
                Select::make('component_id')->label(__('Component'))->native()->required()
                    ->options(fn (): array => PayComponent::query()->where('is_active', true)->pluck('name', 'id')->all()),
                TextInput::make('amount_minor')->label(__('Amount override (minor)'))->numeric()->minValue(0),
                TextInput::make('rate')->label(__('Rate override'))->numeric()->minValue(0),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label(__('Name'))->searchable(),
            TextColumn::make('components')->label(__('Components'))->formatStateUsing(fn ($state): int => is_array($state) ? count($state) : 0)->badge()->color('gray'),
            IconColumn::make('is_active')->label(__('Active'))->boolean(),
        ])->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageSalaryStructures::route('/')];
    }
}
