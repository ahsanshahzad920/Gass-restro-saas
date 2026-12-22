<?php

declare(strict_types=1);

namespace App\Support\Hr;

use App\Models\Hr\Attendance;
use App\Models\Hr\LeaveApprovalRule;
use App\Models\Hr\LeavePolicy;
use App\Models\Hr\LeaveRequest;
use App\Models\User;
use App\Support\Branches\BusinessDay;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * The one way leave requests change state: draft → submitted → approved | rejected | cancelled.
 * Approving deducts the balance (as a 'taken' transaction) and marks attendance; cancelling an
 * approved request gives the balance back. Every move is logged by the HR state machine.
 */
final class LeaveService
{
    private const GRAPH = [
        'draft' => ['submitted', 'cancelled'],
        'submitted' => ['approved', 'rejected', 'cancelled'],
        'approved' => ['cancelled'],
    ];

    public function __construct(private LeaveCalculator $calculator, private Balances $balances) {}

    /** Validate + compute days, submit, and auto-approve when the rule allows. */
    public function submit(LeaveRequest $request, ?User $by = null): LeaveRequest
    {
        $request->loadMissing(['employee', 'leaveType']);
        $rule = $this->rule($request);

        if (($request->leaveType->requires_attachment || $rule?->requires_attachment) && blank($request->attachment_path)) {
            throw ValidationException::withMessages(['attachment_path' => __('This leave needs an attachment.')]);
        }

        $request->forceFill(['effective_days' => $this->calculator->forRequest($request)])->save();
        HrStateMachine::transition($request, 'status', 'submitted', self::GRAPH);

        if (! $request->leaveType->requires_approval
            || ($rule?->auto_approve_up_to_days !== null && (float) $request->effective_days <= (float) $rule->auto_approve_up_to_days)) {
            $this->approve($request, $by);
        }

        return $request;
    }

    public function approve(LeaveRequest $request, ?User $by = null): LeaveRequest
    {
        $request->loadMissing(['employee', 'leaveType']);
        $year = CarbonImmutable::parse((string) $request->start_date)->year;

        if ($request->leaveType->deducts_balance) {
            $policy = $this->policy($request);
            $remaining = $this->balances->current($request->employee, $request->leaveType, $year);
            if (! ($policy?->allow_negative_balance ?? false) && $remaining - (float) $request->effective_days < 0) {
                throw ValidationException::withMessages(['effective_days' => __('Not enough leave balance.')]);
            }
        }

        HrStateMachine::transition($request, 'status', 'approved', self::GRAPH);
        $request->forceFill(['approved_by' => $by?->id, 'decided_at' => now()])->save();

        if ($request->leaveType->deducts_balance) {
            $this->balances->apply($request->employee, $request->leaveType, $year, 'taken', -(float) $request->effective_days, 'Leave #'.$request->id, $by);
        }
        if ($request->leaveType->affects_attendance) {
            $this->markAttendance($request);
        }

        return $request;
    }

    public function reject(LeaveRequest $request, string $reason, ?User $by = null): LeaveRequest
    {
        HrStateMachine::transition($request, 'status', 'rejected', self::GRAPH, $reason);
        $request->forceFill(['approved_by' => $by?->id, 'decided_at' => now(), 'decision_reason' => $reason])->save();

        return $request;
    }

    /** Cancel a request; if it was approved and had deducted balance, give it back. */
    public function cancel(LeaveRequest $request, ?string $reason = null, ?User $by = null): LeaveRequest
    {
        $wasApproved = $request->status === 'approved';
        $request->loadMissing(['employee', 'leaveType']);
        HrStateMachine::transition($request, 'status', 'cancelled', self::GRAPH, $reason);

        if ($wasApproved && $request->leaveType->deducts_balance) {
            $year = CarbonImmutable::parse((string) $request->start_date)->year;
            $this->balances->apply($request->employee, $request->leaveType, $year, 'adjustment', (float) $request->effective_days, 'Cancelled leave #'.$request->id, $by);
        }

        return $request;
    }

    private function markAttendance(LeaveRequest $request): void
    {
        $tz = BusinessDay::timezone($request->employee->loadMissing('branch')->branch);
        $from = CarbonImmutable::parse((string) $request->start_date, $tz)->startOfDay();
        $to = CarbonImmutable::parse((string) $request->end_date, $tz)->startOfDay();
        // Attendance is a record of days that have happened; approved future leave lives in the
        // leave calendar, not as attendance rows. Never mark a day after today.
        $today = CarbonImmutable::now($tz)->startOfDay();
        if ($to->greaterThan($today)) {
            $to = $today;
        }

        for ($day = $from; $day->lessThanOrEqualTo($to); $day = $day->addDay()) {
            if (WorkCalendar::isWorkingDay($request->employee, $day)) {
                Attendance::query()->updateOrCreate(
                    ['employee_id' => $request->employee->id, 'work_date' => $day->toDateString()],
                    ['branch_id' => $request->employee->branch_id, 'status' => 'on_leave'],
                );
            }
        }
    }

    private function rule(LeaveRequest $request): ?LeaveApprovalRule
    {
        return LeaveApprovalRule::query()->where('is_active', true)->where('leave_type_id', $request->leave_type_id)
            ->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $request->employee->branch_id))
            ->orderByRaw('branch_id is null')->first();
    }

    private function policy(LeaveRequest $request): ?LeavePolicy
    {
        return LeavePolicy::query()->where('is_active', true)->where('leave_type_id', $request->leave_type_id)
            ->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $request->employee->branch_id))
            ->where(fn ($q) => $q->whereNull('employment_type')->orWhere('employment_type', $request->employee->employment_type))
            ->orderByDesc('priority')->first();
    }
}
