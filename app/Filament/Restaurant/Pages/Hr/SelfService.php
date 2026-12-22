<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Pages\Hr;

use App\Filament\Restaurant\RestaurantResource;
use App\Models\Hr\Attendance;
use App\Models\Hr\Employee;
use App\Models\Hr\LeaveBalance;
use App\Models\Hr\Payslip;
use App\Models\Hr\ShiftAssignment;
use App\Support\Hr\ClockService;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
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

    public function clock(): void
    {
        $employee = $this->employee();
        if ($employee === null) {
            return;
        }
        $type = app(ClockService::class)->toggle($employee, 'web');
        Notification::make()->success()->title($type === 'in' ? __('Clocked in') : __('Clocked out'))->send();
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
            'balances' => LeaveBalance::query()->where('employee_id', $employee->id)->with('leaveType')->orderByDesc('year')->get(),
            'payslips' => Payslip::query()->where('employee_id', $employee->id)->whereIn('status', ['approved', 'paid'])->with('run.period')->orderByDesc('id')->limit(12)->get(),
        ];
    }
}
