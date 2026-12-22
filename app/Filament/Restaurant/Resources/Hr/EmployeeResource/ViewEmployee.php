<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\Hr\EmployeeResource;

use App\Filament\Restaurant\Resources\Hr\EmployeeResource;
use App\Models\Hr\BalanceTransaction;
use App\Models\Hr\Employee;
use App\Support\Hr\HrAudit;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Collection;

/**
 * The employee 360° page: a header plus permission-gated tabs (overview, employment, bank/ID,
 * documents, salary, shifts, attendance, overtime, leave, balances, payslips and activity).
 */
class ViewEmployee extends ViewRecord
{
    protected static string $resource = EmployeeResource::class;

    protected string $view = 'filament.restaurant.hr.employee';

    public function getTitle(): string
    {
        return $this->record->name;
    }

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make()
                ->visible(fn (): bool => EmployeeResource::allowed('update'))
                ->mutateRecordDataUsing(function (array $data): array {
                    if (EmployeeResource::canSeeBank()) {
                        HrAudit::revealed($this->record, 'bank');
                    }

                    return $data;
                }),
            DeleteAction::make()->visible(fn (): bool => EmployeeResource::allowed('delete')),
        ];
    }

    /** Whether the current user may see a given tab. */
    public function may(string $permission): bool
    {
        return auth()->user()?->can($permission) ?? false;
    }

    /**
     * The tabs this viewer may see, as key => label. The blade renders a button and a panel per key.
     *
     * @return array<string, string>
     */
    public function tabs(): array
    {
        $tabs = [
            'overview' => __('Overview'),
            'employment' => __('Employment'),
        ];
        if (EmployeeResource::canSeeBank()) {
            $tabs['bank'] = __('Bank & ID');
        }
        if (EmployeeResource::canSeeDocuments()) {
            $tabs['documents'] = __('Documents');
        }
        if (EmployeeResource::canSeeSalary()) {
            $tabs['salary'] = __('Salary');
        }
        if ($this->may('hrms.shifts.view')) {
            $tabs['shifts'] = __('Shifts');
        }
        if ($this->may('hrms.attendance.view')) {
            $tabs['attendance'] = __('Attendance');
            $tabs['overtime'] = __('Overtime');
        }
        if ($this->may('hrms.leave.view')) {
            $tabs['leave'] = __('Leave requests');
            $tabs['balances'] = __('Leave balances');
            $tabs['transactions'] = __('Balance transactions');
        }
        if ($this->may('hrms.payroll.view')) {
            $tabs['payslips'] = __('Payslips');
        }
        $tabs['activity'] = __('Activity');

        return $tabs;
    }

    public function shiftAssignments(): Collection
    {
        return $this->record->shiftAssignments()->with('shift')->orderByDesc('effective_from')->get();
    }

    public function attendances(): Collection
    {
        return $this->record->attendances()->orderByDesc('work_date')->limit(30)->get();
    }

    public function overtimeRequests(): Collection
    {
        return $this->record->overtimeRequests()->orderByDesc('work_date')->limit(30)->get();
    }

    public function leaveRequests(): Collection
    {
        return $this->record->leaveRequests()->with('leaveType')->orderByDesc('start_date')->limit(30)->get();
    }

    public function leaveBalances(): Collection
    {
        return $this->record->leaveBalances()->with('leaveType')->orderByDesc('year')->get();
    }

    public function balanceTransactions(): Collection
    {
        $balanceIds = $this->record->leaveBalances()->pluck('id');

        return BalanceTransaction::query()->whereIn('leave_balance_id', $balanceIds)
            ->with('balance.leaveType')->orderByDesc('id')->limit(50)->get();
    }

    public function salaryProfiles(): Collection
    {
        return $this->record->salaryProfiles()->with('structure')->orderByDesc('effective_from')->get();
    }

    public function payslips(): Collection
    {
        return $this->record->payslips()->with('run.period')->orderByDesc('id')->limit(30)->get();
    }

    public function activity(): Collection
    {
        return \App\Models\Activity::query()
            ->where('tenant_id', tenant()?->getTenantKey())
            ->where('subject_type', Employee::class)->where('subject_id', $this->record->id)
            ->with('causer')->latest()->limit(50)->get();
    }

    /** Mask a sensitive value to its last four characters, e.g. "•••• 6789". */
    public static function mask(?string $value): string
    {
        $value = (string) $value;

        return $value === '' ? '—' : '•••• '.mb_substr($value, -4);
    }
}
