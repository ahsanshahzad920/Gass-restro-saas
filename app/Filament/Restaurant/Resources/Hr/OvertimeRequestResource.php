<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\Hr;

use App\Filament\Restaurant\Resources\Hr\OvertimeRequestResource\ManageOvertimeRequests;
use App\Models\Hr\OvertimeRequest;
use App\Support\Hr\HrStateMachine;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Overtime approvals: requested → approved | rejected, through the HR state machine. */
class OvertimeRequestResource extends HrResource
{
    protected static ?string $model = OvertimeRequest::class;

    protected static string $permission = 'hrms.attendance';

    /** @var array<string, string> */
    protected static array $abilities = ['viewAny' => 'view', 'view' => 'view'];

    protected static string|BackedEnum|null $navigationIcon = 'lucide-timer';

    protected static ?int $navigationSort = 33;

    /** requested → approved | rejected. */
    private const GRAPH = ['requested' => ['approved', 'rejected']];

    public static function getModelLabel(): string
    {
        return __('overtime request');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Overtime');
    }

    public static function getEloquentQuery(): Builder
    {
        $ids = static::visibleBranchIds();

        return $ids === null ? parent::getEloquentQuery()
            : parent::getEloquentQuery()->whereHas('employee', fn (Builder $q) => $q->whereIn('branch_id', $ids));
    }

    protected static function canApprove(): bool
    {
        return auth()->user()?->can('hrms.attendance.approve_overtime') ?? false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('employee'))
            ->defaultSort('work_date', 'desc')
            ->columns([
                TextColumn::make('work_date')->label(__('Date'))->date(),
                TextColumn::make('employee.name')->label(__('Employee'))->searchable(),
                TextColumn::make('requested_minutes')->label(__('Requested'))->suffix(' min'),
                TextColumn::make('approved_minutes')->label(__('Approved'))->suffix(' min')->placeholder('—'),
                TextColumn::make('status')->label(__('Status'))->badge()
                    ->color(fn (string $state): string => match ($state) {'approved' => 'success', 'rejected' => 'danger', default => 'gray'}),
            ])
            ->recordActions([
                Action::make('approve')->label(__('Approve'))->icon('lucide-check')->color('success')
                    ->visible(fn (OvertimeRequest $r): bool => static::canApprove() && $r->status === 'requested')
                    ->schema([TextInput::make('approved_minutes')->label(__('Approve minutes'))->integer()->minValue(0)->required()])
                    ->fillForm(fn (OvertimeRequest $r): array => ['approved_minutes' => $r->requested_minutes])
                    ->action(function (OvertimeRequest $record, array $data): void {
                        $record->forceFill(['approved_minutes' => (int) $data['approved_minutes'], 'approved_by' => auth()->id()])->save();
                        HrStateMachine::transition($record, 'status', 'approved', self::GRAPH);
                        Notification::make()->success()->title(__('Overtime approved'))->send();
                    }),
                Action::make('reject')->label(__('Reject'))->icon('lucide-x')->color('danger')
                    ->visible(fn (OvertimeRequest $r): bool => static::canApprove() && $r->status === 'requested')
                    ->schema([Textarea::make('reason')->label(__('Reason'))->required()->maxLength(255)])
                    ->action(function (OvertimeRequest $record, array $data): void {
                        $record->forceFill(['approved_minutes' => 0])->save();
                        HrStateMachine::transition($record, 'status', 'rejected', self::GRAPH, $data['reason']);
                        Notification::make()->success()->title(__('Overtime rejected'))->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageOvertimeRequests::route('/')];
    }
}
