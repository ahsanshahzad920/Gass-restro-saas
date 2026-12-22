<?php

declare(strict_types=1);

namespace App\Support\Hr;

use App\Models\Hr\Employee;

/** Records in the activity log each time someone reveals an employee's salary or bank/ID details. */
final class HrAudit
{
    public static function revealed(Employee $employee, string $what): void
    {
        activity('hr')->causedBy(auth()->user())->performedOn($employee)
            ->event('hr.revealed_'.$what)->log('Revealed '.$what);
    }
}
