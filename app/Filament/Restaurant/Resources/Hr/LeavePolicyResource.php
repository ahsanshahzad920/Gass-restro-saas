<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\Hr;

use App\Filament\Restaurant\Resources\Hr\LeavePolicyResource\ManageLeavePolicies;
use App\Models\Hr\LeavePolicy;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class LeavePolicyResource extends HrResource
{
    protected static ?string $model = LeavePolicy::class;

    protected static string $permission = 'hrms.leave';

    /** @var array<string, string> */
    protected static array $abilities = ['viewAny' => 'manage_types_policies', 'view' => 'manage_types_policies', 'create' => 'manage_types_policies', 'update' => 'manage_types_policies', 'delete' => 'manage_types_policies', 'restore' => 'manage_types_policies', 'export' => 'manage_types_policies'];

    protected static string|BackedEnum|null $navigationIcon = 'lucide-scale';

    protected static ?int $navigationSort = 41;

    public static function getModelLabel(): string
    {
        return __('leave policy');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Leave policies');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('leave_type_id')->label(__('Leave type'))->native()->required()->relationship('leaveType', 'name'),
            Select::make('branch_id')->label(__('Branch'))->native()->relationship('branch', 'name')->placeholder(__('All branches')),
            Select::make('employment_type')->label(__('Employment type'))->native()
                ->options(['full_time' => __('Full-time'), 'part_time' => __('Part-time'), 'casual' => __('Casual'), 'contractor' => __('Contractor')])->placeholder(__('Any')),
            TextInput::make('max_balance_days')->label(__('Max balance (days)'))->numeric()->minValue(0),
            Select::make('accrual')->label(__('Accrual'))->native()->default('yearly')->live()
                ->options(['none' => __('None'), 'monthly' => __('Monthly'), 'yearly' => __('Yearly'), 'per_hours' => __('Per hours worked')]),
            TextInput::make('days_per_period')->label(__('Days per period'))->numeric()->minValue(0)->default(0)->visible(fn (Get $get): bool => $get('accrual') !== 'none'),
            Select::make('accrual_start')->label(__('Accrual starts'))->native()->default('year_start')
                ->options(['year_start' => __('Start of year'), 'hire_date' => __('Hire date')]),
            Toggle::make('prorate_on_hire')->label(__('Prorate in the hire year'))->default(true),
            Toggle::make('carryover_enabled')->label(__('Carry over unused leave'))->default(false)->live(),
            TextInput::make('carryover_max_days')->label(__('Carryover cap (days)'))->numeric()->minValue(0)->visible(fn (Get $get): bool => (bool) $get('carryover_enabled')),
            TextInput::make('carryover_expiry_months')->label(__('Carryover expires after (months)'))->integer()->minValue(0)->visible(fn (Get $get): bool => (bool) $get('carryover_enabled')),
            Toggle::make('allow_negative_balance')->label(__('Allow a negative balance'))->default(false),
            TextInput::make('priority')->label(__('Priority (higher wins)'))->integer()->minValue(0)->default(0),
            DatePicker::make('effective_from')->label(__('Effective from'))->native(false),
            DatePicker::make('effective_to')->label(__('Effective to'))->native(false),
            Toggle::make('is_active')->label(__('Active'))->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['leaveType', 'branch']))
            ->columns([
                TextColumn::make('leaveType.name')->label(__('Leave type'))->searchable(),
                TextColumn::make('branch.name')->label(__('Branch'))->badge()->color('gray')->placeholder(__('All')),
                TextColumn::make('accrual')->label(__('Accrual'))->badge(),
                TextColumn::make('days_per_period')->label(__('Per period')),
                IconColumn::make('carryover_enabled')->label(__('Carryover'))->boolean(),
                IconColumn::make('is_active')->label(__('Active'))->boolean(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageLeavePolicies::route('/')];
    }
}
