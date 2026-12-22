<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Pages\Hr;

use App\Filament\Restaurant\RestaurantResource;
use App\Models\Hr\Attendance;
use App\Models\Hr\ClockEvent;
use App\Models\Hr\Employee;
use App\Models\Hr\LeaveBalance;
use App\Models\Hr\LeaveRequest;
use App\Models\Hr\LeaveType;
use App\Models\Hr\Payslip;
use App\Models\Hr\ShiftAssignment;
use App\Support\Branches\BusinessDay;
use App\Support\Hr\ClockService;
use App\Support\Hr\LeaveService;
use Carbon\CarbonImmutable;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/** An employee's own HR: profile, shifts, clock in/out, attendance, leave balances and payslips. */
class SelfService extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'lucide-user-round';

    protected static string|UnitEnum|null $navigationGroup = 'HR';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'my-hr';

    protected string $view = 'filament.restaurant.hr.self-service';

    public static function getNavigationLabel(): string
    {
        return __('My HR');
    }

    public function getTitle(): string
    {
        return __('My HR');
    }

    public static function canAccess(): bool
    {
        return RestaurantResource::moduleOn('hr') && (auth()->user()?->can('hrms.self.view') ?? false);
    }

    public function employee(): ?Employee
    {
        return Employee::query()->where('user_id', auth()->id())->first();
    }

    public function clockedIn(): bool
    {
        $employee = $this->employee();

        return $employee !== null && app(ClockService::class)->isClockedIn($employee);
    }

    /** Today's date in the branch timezone (not the browser's), for defaults, min dates and "today" rows. */
    public function branchToday(): string
    {
        $employee = $this->employee();

        return $employee === null
            ? CarbonImmutable::now()->toDateString()
            : CarbonImmutable::now(BusinessDay::timezone($employee->loadMissing('branch')->branch))->toDateString();
    }

    /** If the employee is currently clocked in, the start time of the open shift in the branch timezone (H:i); else null. */
    public function onShiftSince(): ?string
    {
        $employee = $this->employee();
        if ($employee === null || ! app(ClockService::class)->isClockedIn($employee)) {
            return null;
        }
        $lastIn = ClockEvent::query()->where('employee_id', $employee->id)->where('type', 'in')
            ->orderByDesc('happened_at')->orderByDesc('id')->first();
        if ($lastIn === null) {
            return null;
        }
        $tz = BusinessDay::timezone($employee->loadMissing('branch')->branch);

        return CarbonImmutable::parse($lastIn->happened_at)->setTimezone($tz)->format('H:i');
    }

    public function clock(): void
    {
        $employee = $this->employee();
        if ($employee === null) {
            return;
        }
        $type = app(ClockService::class)->toggle($employee, 'web');
        Notification::make()->success()->title($type === 'in' ? __('Clocked in') : __('Clocked out'))->send();
    }

    /** "Request leave" opens a form that submits a leave request into the approval flow. */
    public function requestLeaveAction(): Action
    {
        return Action::make('requestLeave')->label(__('Request leave'))->icon('lucide-plane')
            ->visible(fn (): bool => $this->employee() !== null)
            ->modalHeading(__('Request leave'))
            ->schema([
                Select::make('leave_type_id')->label(__('Type'))->native()->required()->live()
                    ->options(fn (): array => LeaveType::query()->orderBy('name')->pluck('name', 'id')->all()),
                DatePicker::make('start_date')->label(__('From'))->native(false)->required()
                    ->default(fn (): string => $this->branchToday())->minDate(fn (): string => $this->branchToday()),
                DatePicker::make('end_date')->label(__('To'))->native(false)->required()->afterOrEqual('start_date')
                    ->default(fn (): string => $this->branchToday())->minDate(fn (): string => $this->branchToday()),
                Toggle::make('start_half')->label(__('Start is a half-day')),
                Toggle::make('end_half')->label(__('End is a half-day')),
                TextInput::make('hours')->label(__('Hours'))->numeric()->minValue(0)
                    ->visible(fn (Get $get): bool => LeaveType::query()->whereKey($get('leave_type_id'))->value('unit') === 'hour'),
                Textarea::make('reason')->label(__('Reason'))->maxLength(255),
                FileUpload::make('attachment_path')->label(__('Attachment'))->disk('local')->directory(fn (): string => 'hr/'.tenant()?->getTenantKey()),
            ])
            ->action(function (array $data): void {
                $employee = $this->employee();
                if ($employee === null) {
                    return;
                }
                try {
                    $request = LeaveRequest::query()->create([
                        'employee_id' => $employee->id,
                        'leave_type_id' => $data['leave_type_id'],
                        'start_date' => $data['start_date'],
                        'end_date' => $data['end_date'],
                        'start_half' => (bool) ($data['start_half'] ?? false),
                        'end_half' => (bool) ($data['end_half'] ?? false),
                        'hours' => $data['hours'] ?? null,
                        'reason' => $data['reason'] ?? null,
                        'attachment_path' => $data['attachment_path'] ?? null,
                        'status' => 'draft',
                    ]);
                    app(LeaveService::class)->submit($request, auth()->user());
                    Notification::make()->success()->title(__('Leave requested'))->send();
                } catch (ValidationException $e) {
                    Notification::make()->danger()->title(collect($e->errors())->flatten()->first())->send();
                }
            });
    }

    /** Cancel one of the employee's own pending or approved requests. */
    public function cancelLeave(int $id): void
    {
        $employee = $this->employee();
        $request = LeaveRequest::query()->where('employee_id', $employee?->id)->whereKey($id)->first();
        if ($request === null || ! in_array($request->status, ['draft', 'submitted', 'approved'], true)) {
            return;
        }
        try {
            app(LeaveService::class)->cancel($request, __('Cancelled by employee'), auth()->user());
            Notification::make()->success()->title(__('Request cancelled'))->send();
        } catch (ValidationException $e) {
            Notification::make()->danger()->title(collect($e->errors())->flatten()->first())->send();
        }
    }

    /** @return array<string, \Illuminate\Support\Collection<int, mixed>> */
    public function panels(): array
    {
        $employee = $this->employee();
        if ($employee === null) {
            return [];
        }

        return [
            'shifts' => ShiftAssignment::query()->where('employee_id', $employee->id)
                ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', now()->toDateString()))
                ->with('shift')->get(),
            'attendance' => Attendance::query()->where('employee_id', $employee->id)->orderByDesc('work_date')->limit(14)->get(),
            // Current year first, then upcoming years ascending (2026 above 2027).
            'balances' => LeaveBalance::query()->where('employee_id', $employee->id)->with('leaveType')
                ->orderByRaw('(year = ?) desc, year asc', [(int) substr($this->branchToday(), 0, 4)])->get(),
            'requests' => LeaveRequest::query()->where('employee_id', $employee->id)->with('leaveType')->orderByDesc('start_date')->limit(12)->get(),
            'payslips' => Payslip::query()->where('employee_id', $employee->id)->whereIn('status', ['approved', 'paid'])->with('run.period')->orderByDesc('id')->limit(12)->get(),
        ];
    }
}
