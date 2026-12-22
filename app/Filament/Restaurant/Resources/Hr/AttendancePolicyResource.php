<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\Hr;

use App\Filament\Restaurant\Resources\Hr\AttendancePolicyResource\ManageAttendancePolicies;
use App\Models\Hr\AttendancePolicy;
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

class AttendancePolicyResource extends HrResource
{
    protected static ?string $model = AttendancePolicy::class;

    protected static string $permission = 'hrms.attendance';

    /** @var array<string, string> */
    protected static array $abilities = ['viewAny' => 'manage_policies', 'view' => 'manage_policies', 'create' => 'manage_policies', 'update' => 'manage_policies', 'delete' => 'manage_policies', 'restore' => 'manage_policies', 'export' => 'manage_policies'];

    protected static string|BackedEnum|null $navigationIcon = 'lucide-sliders-horizontal';

    protected static ?int $navigationSort = 35;

    public static function getModelLabel(): string
    {
        return __('attendance policy');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Attendance policies');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label(__('Name'))->required()->maxLength(96),
            Select::make('scope')->label(__('Applies to'))->native()->live()->default('global')->required()
                ->options(['global' => __('Everyone'), 'branch' => __('A branch'), 'department' => __('A department'), 'employee' => __('One employee')]),
            Select::make('branch_id')->label(__('Branch'))->native()->relationship('branch', 'name')
                ->visible(fn (Get $get): bool => in_array($get('scope'), ['branch', 'department'], true)),
            TextInput::make('priority')->label(__('Priority (higher wins)'))->integer()->minValue(0)->default(0),
            Select::make('rounding_type')->label(__('Rounding'))->native()->default('none')
                ->options(['none' => __('None'), 'nearest' => __('Nearest'), 'up' => __('Round up'), 'down' => __('Round down')]),
            TextInput::make('rounding_minutes')->label(__('Rounding (minutes)'))->integer()->minValue(1)->default(5),
            TextInput::make('grace_minutes')->label(__('Grace (minutes)'))->integer()->minValue(0)->default(5),
            TextInput::make('mandatory_break_after_minutes')->label(__('Mandatory break after (minutes)'))->integer()->minValue(0),
            TextInput::make('mandatory_break_minutes')->label(__('Break length (minutes)'))->integer()->minValue(0)->default(0),
            Toggle::make('overtime_enabled')->label(__('Count overtime'))->default(true)->live(),
            Toggle::make('overtime_requires_approval')->label(__('Overtime needs approval'))->default(true)->visible(fn (Get $get): bool => (bool) $get('overtime_enabled')),
            TextInput::make('daily_overtime_after_minutes')->label(__('Overtime after (minutes/day)'))->integer()->minValue(0)->default(480)->visible(fn (Get $get): bool => (bool) $get('overtime_enabled')),
            TextInput::make('overtime_rounding_minutes')->label(__('Overtime rounding (minutes)'))->integer()->minValue(1)->default(15)->visible(fn (Get $get): bool => (bool) $get('overtime_enabled')),
            TextInput::make('multiplier_normal')->label(__('Overtime rate ×'))->numeric()->minValue(1)->default(1.5)->visible(fn (Get $get): bool => (bool) $get('overtime_enabled')),
            TextInput::make('multiplier_holiday')->label(__('Holiday rate ×'))->numeric()->minValue(1)->default(2),
            DatePicker::make('effective_from')->label(__('Effective from'))->native(false),
            DatePicker::make('effective_to')->label(__('Effective to'))->native(false),
            Toggle::make('is_active')->label(__('Active'))->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('priority', 'desc')
            ->columns([
                TextColumn::make('name')->label(__('Name'))->searchable(),
                TextColumn::make('scope')->label(__('Scope'))->badge(),
                TextColumn::make('grace_minutes')->label(__('Grace'))->suffix(' min'),
                TextColumn::make('daily_overtime_after_minutes')->label(__('OT after'))->suffix(' min'),
                TextColumn::make('priority')->label(__('Priority'))->numeric(),
                IconColumn::make('is_active')->label(__('Active'))->boolean(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageAttendancePolicies::route('/')];
    }
}
