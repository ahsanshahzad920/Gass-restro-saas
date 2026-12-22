<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\Hr;

use App\Filament\Restaurant\Resources\Hr\ShiftAssignmentResource\ManageShiftAssignments;
use App\Models\Hr\ShiftAssignment;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** The roster: which employees work which shift on which weekdays, over an effective date range. */
class ShiftAssignmentResource extends HrResource
{
    protected static ?string $model = ShiftAssignment::class;

    protected static string $permission = 'hrms.shifts';

    /** @var array<string, string> */
    protected static array $abilities = ['viewAny' => 'assign', 'view' => 'assign', 'create' => 'assign', 'update' => 'assign', 'delete' => 'assign', 'restore' => 'assign', 'export' => 'assign'];

    protected static string|BackedEnum|null $navigationIcon = 'lucide-calendar-range';

    protected static ?int $navigationSort = 31;

    /** @var array<int, string> */
    public const WEEKDAYS = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];

    public static function getModelLabel(): string
    {
        return __('roster assignment');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Roster');
    }

    public static function getEloquentQuery(): Builder
    {
        $ids = static::visibleBranchIds();

        return $ids === null ? parent::getEloquentQuery()
            : parent::getEloquentQuery()->whereHas('employee', fn (Builder $q) => $q->whereIn('branch_id', $ids));
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('employee_id')->label(__('Employee'))->native()->searchable()->required()
                ->relationship('employee', 'name', fn (Builder $query) => static::scopeToBranches($query)),
            Select::make('shift_id')->label(__('Shift'))->native()->required()
                ->relationship('shift', 'name', fn (Builder $query) => static::scopeToBranches($query->where('is_active', true))),
            CheckboxList::make('weekdays')->label(__('Weekdays'))->options(self::WEEKDAYS)->columns(7)->required()->columnSpanFull(),
            DatePicker::make('effective_from')->label(__('From'))->native(false)->required()->default(now()),
            DatePicker::make('effective_to')->label(__('To (optional)'))->native(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['employee', 'shift']))
            ->defaultSort('effective_from', 'desc')
            ->columns([
                TextColumn::make('employee.name')->label(__('Employee'))->searchable(),
                TextColumn::make('shift.name')->label(__('Shift')),
                TextColumn::make('weekdays')->label(__('Days'))->badge()
                    ->formatStateUsing(fn ($state): string => self::WEEKDAYS[(int) $state] ?? (string) $state),
                TextColumn::make('effective_from')->label(__('From'))->date(),
                TextColumn::make('effective_to')->label(__('To'))->date()->placeholder(__('Ongoing')),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageShiftAssignments::route('/')];
    }
}
