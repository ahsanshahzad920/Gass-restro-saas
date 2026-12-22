<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\Hr;

use App\Filament\Restaurant\Resources\Hr\LeaveApprovalRuleResource\ManageLeaveApprovalRules;
use App\Models\Hr\LeaveApprovalRule;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class LeaveApprovalRuleResource extends HrResource
{
    protected static ?string $model = LeaveApprovalRule::class;

    protected static string $permission = 'hrms.leave';

    /** @var array<string, string> */
    protected static array $abilities = ['viewAny' => 'manage_types_policies', 'view' => 'manage_types_policies', 'create' => 'manage_types_policies', 'update' => 'manage_types_policies', 'delete' => 'manage_types_policies', 'restore' => 'manage_types_policies', 'export' => 'manage_types_policies'];

    protected static string|BackedEnum|null $navigationIcon = 'lucide-check-check';

    protected static ?int $navigationSort = 42;

    public static function getModelLabel(): string
    {
        return __('approval rule');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Leave approval rules');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('leave_type_id')->label(__('Leave type'))->native()->required()->relationship('leaveType', 'name'),
            Select::make('branch_id')->label(__('Branch'))->native()->relationship('branch', 'name')->placeholder(__('All branches')),
            TextInput::make('auto_approve_up_to_days')->label(__('Auto-approve up to (days)'))->numeric()->minValue(0)
                ->helperText(__('Leave at or under this is approved automatically. Empty = always needs a person.')),
            CheckboxList::make('approver_chain')->label(__('Approver chain'))->options(['manager' => __('Manager'), 'hr' => __('HR')])->columns(2),
            Toggle::make('requires_attachment')->label(__('Needs an attachment'))->default(false),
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
                TextColumn::make('auto_approve_up_to_days')->label(__('Auto-approve ≤'))->placeholder('—')->suffix(' days'),
                IconColumn::make('is_active')->label(__('Active'))->boolean(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageLeaveApprovalRules::route('/')];
    }
}
