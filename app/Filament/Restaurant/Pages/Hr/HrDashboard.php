<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Pages\Hr;

use App\Filament\Restaurant\RestaurantResource;
use App\Models\Hr\Attendance;
use App\Models\Hr\Employee;
use App\Models\Hr\EmployeeDocument;
use App\Models\Hr\LeaveRequest;
use App\Models\Hr\OvertimeRequest;
use App\Models\Hr\Payslip;
use App\Support\Branches\LocalTime;
use BackedEnum;
use Filament\Pages\Page;
use UnitEnum;

/** HR overview: headcount, who is in today, pending approvals, expiring documents and payroll cost. */
class HrDashboard extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'lucide-gauge';

    protected static string|UnitEnum|null $navigationGroup = 'HR';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'hr';

    protected string $view = 'filament.restaurant.hr.dashboard';

    public static function getNavigationLabel(): string
    {
        return __('HR dashboard');
    }

    public function getTitle(): string
    {
        return __('HR dashboard');
    }

    public static function canAccess(): bool
    {
        return RestaurantResource::moduleOn('hr') && (auth()->user()?->can('hrms.dashboard.view') ?? false);
    }

    /** @return array<string, int|string> Only the widgets the current user is allowed to see. */
    public function widgets(): array
    {
        $user = auth()->user();
        $today = LocalTime::now()->toDateString();
        $widgets = [];

        if ($user?->can('hrms.employees.view')) {
            $widgets['Total employees'] = Employee::query()->count();
            $widgets['Active employees'] = Employee::query()->where('is_active', true)->count();
        }
        if ($user?->can('hrms.attendance.view')) {
            $widgets['Present today'] = Attendance::query()->where('work_date', $today)->whereIn('status', ['present', 'late'])->count();
            $widgets['Absent today'] = Attendance::query()->where('work_date', $today)->where('status', 'absent')->count();
            $widgets['Late today'] = Attendance::query()->where('work_date', $today)->where('status', 'late')->count();
            $widgets['On leave today'] = Attendance::query()->where('work_date', $today)->where('status', 'on_leave')->count();
        }
        if ($user?->can('hrms.leave.approve')) {
            $widgets['Leave to approve'] = LeaveRequest::query()->where('status', 'submitted')->count();
        }
        if ($user?->can('hrms.attendance.approve_overtime')) {
            $widgets['Overtime to approve'] = OvertimeRequest::query()->where('status', 'requested')->count();
        }
        if ($user?->can('hrms.employees.view_documents')) {
            $widgets['Documents expiring (30 days)'] = EmployeeDocument::query()->whereNotNull('expiry_date')
                ->whereBetween('expiry_date', [$today, LocalTime::now()->addDays(30)->toDateString()])->count();
        }
        if ($user?->can('hrms.payroll.view')) {
            $widgets['Payroll cost (latest run)'] = \App\Filament\Restaurant\Concerns\Money::format((int) Payslip::query()
                ->where('payroll_run_id', \App\Models\Hr\PayrollRun::query()->max('id'))->sum('employer_cost_minor'));
        }

        return $widgets;
    }
}
