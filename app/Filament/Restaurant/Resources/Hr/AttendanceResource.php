<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\Hr;

use App\Filament\Restaurant\Resources\Hr\AttendanceResource\ManageAttendance;
use App\Models\Hr\Attendance;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Computed attendance records (read-only) with a permissioned manual correction and CSV reports. */
class AttendanceResource extends HrResource
{
    protected static ?string $model = Attendance::class;

    protected static string $permission = 'hrms.attendance';

    /** @var array<string, string> Listing/viewing need "view"; there is no create/delete. */
    protected static array $abilities = ['viewAny' => 'view', 'view' => 'view'];

    protected static string|BackedEnum|null $navigationIcon = 'lucide-calendar-check';

    protected static ?int $navigationSort = 32;

    public static function getModelLabel(): string
    {
        return __('attendance record');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Attendance');
    }

    public static function getEloquentQuery(): Builder
    {
        return static::scopeToBranches(parent::getEloquentQuery());
    }

    protected static function canCorrect(): bool
    {
        return auth()->user()?->can('hrms.attendance.edit') ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('worked_minutes')->label(__('Worked (minutes)'))->integer()->minValue(0)->required(),
            TextInput::make('late_minutes')->label(__('Late (minutes)'))->integer()->minValue(0)->required(),
            TextInput::make('overtime_minutes')->label(__('Overtime (minutes)'))->integer()->minValue(0)->required(),
            Select::make('status')->label(__('Status'))->native()->required()
                ->options(['present' => __('Present'), 'late' => __('Late'), 'absent' => __('Absent'), 'on_leave' => __('On leave'), 'holiday' => __('Holiday'), 'half_day' => __('Half day')]),
            Textarea::make('correction_reason')->label(__('Reason for the correction'))->required()->maxLength(255)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['employee', 'shift']))
            ->defaultSort('work_date', 'desc')
            ->columns([
                TextColumn::make('work_date')->label(__('Date'))->date()->sortable(),
                TextColumn::make('employee.name')->label(__('Employee'))->searchable(),
                TextColumn::make('status')->label(__('Status'))->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'present' => 'success', 'late', 'half_day' => 'warning', 'absent' => 'danger', default => 'gray',
                    }),
                TextColumn::make('worked_minutes')->label(__('Worked'))->formatStateUsing(fn ($s): string => number_format(((int) $s) / 60, 1).'h'),
                TextColumn::make('late_minutes')->label(__('Late'))->suffix(' min'),
                TextColumn::make('overtime_minutes')->label(__('OT'))->suffix(' min'),
                TextColumn::make('is_corrected')->label(__('Corrected'))->badge()->formatStateUsing(fn ($s): string => $s ? __('Yes') : '')->color('warning'),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('Status'))->multiple()
                    ->options(['present' => __('Present'), 'late' => __('Late'), 'absent' => __('Absent'), 'on_leave' => __('On leave'), 'holiday' => __('Holiday'), 'half_day' => __('Half day')]),
                SelectFilter::make('branch_id')->label(__('Branch'))->relationship('branch', 'name'),
            ], layout: FiltersLayout::AboveContent)
            ->recordActions([
                Action::make('correct')->label(__('Correct'))->icon('lucide-pencil')->color('warning')
                    ->visible(fn (): bool => static::canCorrect())
                    ->schema(fn (Schema $schema): Schema => static::form($schema))
                    ->fillForm(fn (Attendance $r): array => $r->only(['worked_minutes', 'late_minutes', 'overtime_minutes', 'status']))
                    ->action(function (Attendance $record, array $data): void {
                        $record->forceFill([...$data, 'is_corrected' => true])->save();
                        activity('hr')->causedBy(auth()->user())->performedOn($record)
                            ->event('hr.attendance_corrected')->withProperties(['reason' => $data['correction_reason']])->log('Attendance corrected');
                        Notification::make()->success()->title(__('Attendance corrected'))->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageAttendance::route('/')];
    }
}
