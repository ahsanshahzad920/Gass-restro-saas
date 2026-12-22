<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\Hr;

use App\Filament\Restaurant\Concerns\Money;
use App\Filament\Restaurant\Resources\Hr\SocialSecurityPolicyResource\ManageSocialSecurityPolicies;
use App\Models\Hr\SocialSecurityPolicy;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class SocialSecurityPolicyResource extends HrResource
{
    protected static ?string $model = SocialSecurityPolicy::class;

    protected static string $permission = 'hrms.payroll';

    /** @var array<string, string> */
    protected static array $abilities = ['viewAny' => 'manage_setup', 'view' => 'manage_setup', 'create' => 'manage_setup', 'update' => 'manage_setup', 'delete' => 'manage_setup', 'restore' => 'manage_setup', 'export' => 'manage_setup'];

    protected static string|BackedEnum|null $navigationIcon = 'lucide-shield';

    protected static ?int $navigationSort = 54;

    public static function getModelLabel(): string
    {
        return __('social security policy');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Social security');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label(__('Name'))->required()->maxLength(96),
            Select::make('branch_id')->label(__('Branch'))->native()->relationship('branch', 'name')->placeholder(__('All branches')),
            TextInput::make('employee_rate')->label(__('Employee rate %'))->numeric()->minValue(0)->maxValue(100)->required()->default(0),
            TextInput::make('employer_rate')->label(__('Employer rate %'))->numeric()->minValue(0)->maxValue(100)->required()->default(0),
            Select::make('base_source')->label(__('Base'))->native()->default('gross')->options(['gross' => __('Gross pay'), 'base' => __('Base salary')]),
            Money::field('cap_minor', 'Cap (optional)')->dehydrateStateUsing(fn ($state): ?int => $state === null || $state === '' ? null : Money::toMinor($state)),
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
                TextColumn::make('employee_rate')->label(__('Employee'))->suffix('%'),
                TextColumn::make('employer_rate')->label(__('Employer'))->suffix('%'),
                TextColumn::make('base_source')->label(__('Base'))->badge(),
                IconColumn::make('is_active')->label(__('Active'))->boolean(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageSocialSecurityPolicies::route('/')];
    }
}
