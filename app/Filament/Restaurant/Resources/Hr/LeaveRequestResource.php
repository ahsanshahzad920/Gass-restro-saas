<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\Hr;

use App\Filament\Restaurant\Resources\Hr\LeaveRequestResource\ManageLeaveRequests;
use App\Models\Hr\LeaveRequest;
use App\Support\Hr\LeaveService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class LeaveRequestResource extends HrResource
{
    protected static ?string $model = LeaveRequest::class;

    protected static string $permission = 'hrms.leave';

    /** @var array<string, string> Creating a request here is "for others"; approving uses its own action. */
    protected static array $abilities = ['viewAny' => 'view', 'view' => 'view', 'create' => 'request_for_others', 'update' => 'request_for_others', 'delete' => 'request_for_others', 'restore' => 'view', 'export' => 'view'];

    protected static string|BackedEnum|null $navigationIcon = 'lucide-plane';

    protected static ?int $navigationSort = 43;

    public static function getModelLabel(): string
    {
        return __('leave request');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Leave requests');
    }

    public static function getEloquentQuery(): Builder
    {
        $ids = static::visibleBranchIds();

        return $ids === null ? parent::getEloquentQuery()
            : parent::getEloquentQuery()->whereHas('employee', fn (Builder $q) => $q->whereIn('branch_id', $ids));
    }

    protected static function canApprove(): bool
    {
        return auth()->user()?->can('hrms.leave.approve') ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('employee_id')->label(__('Employee'))->native()->searchable()->required()
                ->relationship('employee', 'name', fn (Builder $query) => static::scopeToBranches($query)),
            Select::make('leave_type_id')->label(__('Leave type'))->native()->required()->relationship('leaveType', 'name'),
            DatePicker::make('start_date')->label(__('From'))->native(false)->required(),
            DatePicker::make('end_date')->label(__('To'))->native(false)->required()->afterOrEqual('start_date'),
            Toggle::make('start_half')->label(__('Half day at the start')),
            Toggle::make('end_half')->label(__('Half day at the end')),
            TextInput::make('hours')->label(__('Hours (for hourly leave)'))->numeric()->minValue(0),
            Textarea::make('reason')->label(__('Reason'))->maxLength(500)->columnSpanFull(),
            FileUpload::make('attachment_path')->label(__('Attachment'))->disk('local')->directory(fn () => 'hr/leave/'.tenant()?->getTenantKey())->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['employee', 'leaveType']))
            ->defaultSort('start_date', 'desc')
            ->columns([
                TextColumn::make('employee.name')->label(__('Employee'))->searchable(),
                TextColumn::make('leaveType.name')->label(__('Type')),
                TextColumn::make('start_date')->label(__('From'))->date(),
                TextColumn::make('end_date')->label(__('To'))->date(),
                TextColumn::make('effective_days')->label(__('Days')),
                TextColumn::make('status')->label(__('Status'))->badge()
                    ->color(fn (string $state): string => match ($state) {'approved' => 'success', 'rejected', 'cancelled' => 'danger', 'submitted' => 'warning', default => 'gray'}),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('Status'))->multiple()
                    ->options(['draft' => __('Draft'), 'submitted' => __('Submitted'), 'approved' => __('Approved'), 'rejected' => __('Rejected'), 'cancelled' => __('Cancelled')])
                    ->default(['submitted']),
            ], layout: FiltersLayout::AboveContent)
            ->recordActions([
                Action::make('submit')->label(__('Submit'))->icon('lucide-send')->color('primary')
                    ->visible(fn (LeaveRequest $r): bool => $r->status === 'draft' && (auth()->user()?->can('hrms.leave.request_for_others') ?? false))
                    ->requiresConfirmation()
                    ->action(fn (LeaveRequest $r) => static::run(fn () => app(LeaveService::class)->submit($r, auth()->user()), __('Submitted'))),
                Action::make('approve')->label(__('Approve'))->icon('lucide-check')->color('success')
                    ->visible(fn (LeaveRequest $r): bool => $r->status === 'submitted' && static::canApprove())
                    ->requiresConfirmation()
                    ->action(fn (LeaveRequest $r) => static::run(fn () => app(LeaveService::class)->approve($r, auth()->user()), __('Approved'))),
                Action::make('reject')->label(__('Reject'))->icon('lucide-x')->color('danger')
                    ->visible(fn (LeaveRequest $r): bool => $r->status === 'submitted' && static::canApprove())
                    ->schema([Textarea::make('reason')->label(__('Reason'))->required()->maxLength(255)])
                    ->action(fn (LeaveRequest $r, array $data) => static::run(fn () => app(LeaveService::class)->reject($r, $data['reason'], auth()->user()), __('Rejected'))),
                Action::make('cancel')->label(__('Cancel'))->icon('lucide-ban')->color('gray')
                    ->visible(fn (LeaveRequest $r): bool => in_array($r->status, ['draft', 'submitted', 'approved'], true) && static::canApprove())
                    ->requiresConfirmation()
                    ->action(fn (LeaveRequest $r) => static::run(fn () => app(LeaveService::class)->cancel($r, null, auth()->user()), __('Cancelled'))),
                DeleteAction::make()->visible(fn (LeaveRequest $r): bool => $r->status === 'draft'),
            ]);
    }

    /** Run a state transition and surface a success or the validation error as a notification. */
    private static function run(callable $fn, string $title): void
    {
        try {
            $fn();
            Notification::make()->success()->title($title)->send();
        } catch (\Illuminate\Validation\ValidationException $e) {
            Notification::make()->danger()->title(collect($e->errors())->flatten()->first())->send();
        }
    }

    public static function getPages(): array
    {
        return ['index' => ManageLeaveRequests::route('/')];
    }
}
