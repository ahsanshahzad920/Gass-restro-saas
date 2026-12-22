<?php

declare(strict_types=1);

/**
 * HR & Payroll (HRMS) — a plan-gated add-on. Permissions are grouped under "HR" in the role editor.
 * Every HR screen/action checks one of these; the Owner always has all of them.
 */
return [
    'key' => 'hr',
    'label' => 'HR & Payroll',
    'group' => 'HR',
    'feature' => 'module.hr', // add-on: shows the "Add-on" pill until it is on the plan
    'requires' => [],
    'permissions' => [
        'hrms.dashboard.view',
        'hrms.employees.view', 'hrms.employees.create', 'hrms.employees.update', 'hrms.employees.delete',
        'hrms.employees.export', 'hrms.employees.view_salary', 'hrms.employees.view_bank', 'hrms.employees.view_documents',
        'hrms.org.manage',
        'hrms.shifts.view', 'hrms.shifts.manage', 'hrms.shifts.assign',
        'hrms.attendance.view', 'hrms.attendance.edit', 'hrms.attendance.approve_overtime', 'hrms.attendance.manage_policies', 'hrms.attendance.manage_geofences',
        'hrms.leave.view', 'hrms.leave.request_for_others', 'hrms.leave.approve', 'hrms.leave.manage_types_policies', 'hrms.leave.adjust_balances',
        'hrms.payroll.view', 'hrms.payroll.manage_setup', 'hrms.payroll.run', 'hrms.payroll.approve', 'hrms.payroll.lock', 'hrms.payroll.pay', 'hrms.payroll.export',
        'hrms.gratuity.view', 'hrms.gratuity.manage', 'hrms.gratuity.distribute',
        // Scopes a manager/approver to their own branch(es) and direct reports unless they also have these.
        'hrms.employees.all_branches', 'hrms.attendance.all_branches', 'hrms.leave.all_branches',
        'hrms.self.view',
    ],
    'descriptions' => [
        'hrms.dashboard.view' => 'See the HR dashboard',
        'hrms.employees.view_salary' => 'See salary figures (otherwise masked)',
        'hrms.employees.view_bank' => 'See bank and ID details (otherwise masked)',
        'hrms.employees.view_documents' => 'See employee documents',
        'hrms.org.manage' => 'Manage departments, designations, document types and holidays',
        'hrms.employees.all_branches' => 'See employees across every branch, not only their own',
        'hrms.self.view' => 'See their own profile, shifts, attendance, leave and payslips',
    ],
    'grants' => [
        'manager' => [
            'hrms.dashboard.view', 'hrms.employees.view',
            'hrms.shifts.view', 'hrms.shifts.manage', 'hrms.shifts.assign',
            'hrms.attendance.view', 'hrms.attendance.edit', 'hrms.attendance.approve_overtime',
            'hrms.leave.view', 'hrms.leave.approve',
            'hrms.self.view',
        ],
        'accountant' => [
            'hrms.dashboard.view', 'hrms.employees.view', 'hrms.employees.view_salary', 'hrms.employees.view_bank',
            'hrms.payroll.view', 'hrms.payroll.manage_setup', 'hrms.payroll.run', 'hrms.payroll.approve', 'hrms.payroll.lock', 'hrms.payroll.pay', 'hrms.payroll.export',
            'hrms.gratuity.view', 'hrms.gratuity.manage', 'hrms.gratuity.distribute',
            'hrms.self.view',
        ],
        'cashier' => ['hrms.self.view'],
        'waiter' => ['hrms.self.view'],
        'kitchen' => ['hrms.self.view'],
        'inventory' => ['hrms.self.view'],
    ],
];
