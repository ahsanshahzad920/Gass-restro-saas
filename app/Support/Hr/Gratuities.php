<?php

declare(strict_types=1);

namespace App\Support\Hr;

use App\Models\Hr\Employee;
use App\Models\Hr\GratuityBatch;
use App\Models\Hr\GratuityShare;
use App\Models\Hr\Attendance;
use App\Models\Membership;
use App\Models\Order;
use Illuminate\Support\Facades\DB;

/**
 * Pools the POS tips collected over a period and splits them among staff — by hours worked or by
 * points per designation — excluding configured roles. Approving a batch persists the shares, which
 * then feed the payroll "from tips" component. Cents are allocated by largest remainder so the shares
 * always add back up to the pool.
 */
final class Gratuities
{
    /** Total POS tips for a batch's branch and period. */
    public function collect(GratuityBatch $batch): int
    {
        $total = (int) Order::query()->where('branch_id', $batch->branch_id)
            ->whereBetween('business_date', [$batch->start_date->toDateString(), $batch->end_date->toDateString()])
            ->sum('tip_minor');
        $batch->forceFill(['collected_minor' => $total, 'status' => 'collected'])->save();

        return $total;
    }

    /** Compute (and store as draft) each eligible employee's share. */
    public function preview(GratuityBatch $batch): \Illuminate\Support\Collection
    {
        $batch->loadMissing('policy');
        $splitBy = $batch->policy?->split_by ?? 'hours';
        $excluded = (array) ($batch->policy?->excluded_roles ?? []);
        $pointsMap = [];
        foreach ((array) ($batch->policy?->points_by_designation ?? []) as $key => $value) {
            is_array($value) ? ($pointsMap[(int) ($value['designation_id'] ?? 0)] = (float) ($value['points'] ?? 0)) : ($pointsMap[(int) $key] = (float) $value);
        }

        $employees = Employee::query()->where('is_active', true)->where('branch_id', $batch->branch_id)->get()
            ->reject(fn (Employee $e): bool => $excluded !== [] && $this->hasExcludedRole($e, $excluded));

        $weights = $employees->mapWithKeys(function (Employee $e) use ($splitBy, $pointsMap, $batch): array {
            $weight = $splitBy === 'points'
                ? (float) ($pointsMap[$e->designation_id] ?? 0)
                : (float) Attendance::query()->where('employee_id', $e->id)
                    ->whereBetween('work_date', [$batch->start_date->toDateString(), $batch->end_date->toDateString()])->sum('worked_minutes') / 60;

            return [$e->id => $weight];
        })->filter(fn ($w): bool => $w > 0);

        $amounts = $this->allocate((int) $batch->collected_minor, $weights->all());

        return DB::transaction(function () use ($batch, $weights, $amounts): \Illuminate\Support\Collection {
            $batch->shares()->delete();
            $shares = collect();
            foreach ($amounts as $employeeId => $amount) {
                $shares->push($batch->shares()->create(['employee_id' => $employeeId, 'basis' => $weights[$employeeId], 'amount_minor' => $amount]));
            }
            if ($batch->status === 'collected') {
                HrStateMachine::transition($batch, 'status', 'previewed', ['collected' => ['previewed']]);
            }

            return $shares;
        });
    }

    public function approve(GratuityBatch $batch): GratuityBatch
    {
        if ($batch->status === 'collected') {
            $this->preview($batch);
        }

        return HrStateMachine::transition($batch, 'status', 'approved', ['previewed' => ['approved']]);
    }

    public function markDistributed(GratuityBatch $batch): GratuityBatch
    {
        return HrStateMachine::transition($batch, 'status', 'distributed', ['approved' => ['distributed']]);
    }

    /** The approved tip share an employee has for a period — fed into payroll's "from_tips" component. */
    public function shareFor(Employee $employee, string $from, string $to): int
    {
        $batches = GratuityBatch::query()->whereIn('status', ['approved', 'distributed'])
            ->where('start_date', '<=', $to)->where('end_date', '>=', $from)->pluck('id');

        return (int) GratuityShare::query()->where('employee_id', $employee->id)->whereIn('gratuity_batch_id', $batches)->sum('amount_minor');
    }

    /**
     * Split a pool across weights so the integer parts sum exactly to the pool (largest remainder).
     *
     * @param  array<int, float>  $weights
     * @return array<int, int>
     */
    private function allocate(int $pool, array $weights): array
    {
        $total = array_sum($weights);
        if ($total <= 0 || $pool <= 0) {
            return [];
        }

        $exact = [];
        $floors = [];
        $allocated = 0;
        foreach ($weights as $id => $weight) {
            $exact[$id] = $pool * $weight / $total;
            $floors[$id] = (int) floor($exact[$id]);
            $allocated += $floors[$id];
        }

        $remainder = $pool - $allocated;
        uksort($floors, fn ($a, $b): int => ($exact[$b] - floor($exact[$b])) <=> ($exact[$a] - floor($exact[$a])));
        foreach (array_keys($floors) as $id) {
            if ($remainder <= 0) {
                break;
            }
            $floors[$id]++;
            $remainder--;
        }

        return $floors;
    }

    /** @param list<string> $excluded */
    private function hasExcludedRole(Employee $employee, array $excluded): bool
    {
        if ($employee->user_id === null) {
            return false;
        }
        $membership = Membership::query()->where('user_id', $employee->user_id)->first();

        return $membership !== null && $employee->user?->hasAnyRole($excluded) === true;
    }
}
