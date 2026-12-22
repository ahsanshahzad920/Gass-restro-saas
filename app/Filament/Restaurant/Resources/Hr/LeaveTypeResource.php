<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\Hr;

use App\Filament\Restaurant\Resources\Hr\LeaveTypeResource\ManageLeaveTypes;
use App\Models\Hr\LeaveType;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class LeaveTypeResource extends HrResource
{
    protected static ?string $model = LeaveType::class;

    protected static string $permission = 'hrms.leave';

    /** @var array<string, string> */
    protected static array $abilities = ['viewAny' => 'manage_types_policies', 'view' => 'manage_types_policies', 'create' => 'manage_types_policies', 'update' => 'manage_types_policies', 'delete' => 'manage_types_policies', 'restore' => 'manage_types_policies', 'export' => 'manage_types_policies'];

    protected static string|BackedEnum|null $navigationIcon = 'lucide-palmtree';

    protected static ?int $navigationSort = 40;

    public static function getModelLabel(): string
    {
        return __('leave type');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Leave types');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('code')->label(__('Code'))->required()->maxLength(24)->placeholder('ANNUAL'),
            TextInput::make('name')->label(__('Name'))->required()->maxLength(96),
            Select::make('unit')->label(__('Taken in'))->native()->default('day')->required()
                ->options(['day' => __('Days'), 'half_day' => __('Half days'), 'hour' => __('Hours')]),
            Toggle::make('is_paid')->label(__('Paid'))->default(true),
            Toggle::make('deducts_balance')->label(__('Deducts from balance'))->default(true),
            Toggle::make('affects_attendance')->label(__('Shows on attendance'))->default(true),
            Toggle::make('requires_approval')->label(__('Needs approval'))->default(true),
            Toggle::make('requires_attachment')->label(__('Needs an attachment'))->default(false),
            Toggle::make('is_active')->label(__('Active'))->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('code')->label(__('Code'))->badge(),
            TextColumn::make('name')->label(__('Name'))->searchable(),
            TextColumn::make('unit')->label(__('Unit'))->badge(),
            IconColumn::make('is_paid')->label(__('Paid'))->boolean(),
            IconColumn::make('requires_approval')->label(__('Approval'))->boolean(),
            IconColumn::make('is_active')->label(__('Active'))->boolean(),
        ])->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageLeaveTypes::route('/')];
    }
}
