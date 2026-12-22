<?php

declare(strict_types=1);

namespace App\Support\Hr;

use App\Models\Hr\BalanceTransaction;
use App\Models\Hr\Employee;
use App\Models\Hr\LeaveBalance;
use App\Models\Hr\LeaveType;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Leave balances are never edited directly: this applies a signed transaction and recaches the total. */
final class Balances
{
    public function apply(Employee $employee, LeaveType $type, int $year, string $kind, float $days, ?string $note = null, ?User $by = null): BalanceTransaction
    {
        return DB::transaction(function () use ($employee, $type, $year, $kind, $days, $note, $by): BalanceTransaction {
            $balance = LeaveBalance::query()->firstOrCreate(
                ['employee_id' => $employee->id, 'leave_type_id' => $type->id, 'year' => $year],
                ['balance_days' => 0],
            );
            $txn = BalanceTransaction::query()->create([
                'leave_balance_id' => $balance->id, 'type' => $kind, 'days' => $days, 'note' => $note, 'user_id' => $by?->id, 'created_at' => now(),
            ]);
            $balance->forceFill(['balance_days' => (float) $balance->transactions()->sum('days')])->save();

            return $txn;
        });
    }

    public function current(Employee $employee, LeaveType $type, int $year): float
    {
        return (float) (LeaveBalance::query()->where('employee_id', $employee->id)->where('leave_type_id', $type->id)->where('year', $year)->value('balance_days') ?? 0);
    }
}
