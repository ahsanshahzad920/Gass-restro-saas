<?php

declare(strict_types=1);

use App\Actions\Hr\ImportEmployees;
use App\Filament\Restaurant\Resources\Hr\EmployeeResource;
use App\Filament\Restaurant\Resources\Hr\EmployeeResource\ManageEmployees;
use App\Models\Branch;
use App\Models\Hr\Department;
use App\Models\Hr\Employee;
use Livewire\Livewire;

/*
 * HRMS Phase 1: organisation + employees. Covers the add-on gate, per-permission access, branch
 * scoping, bank/ID masking, employee CRUD and the CSV importer (dry-run + real).
 */

function hrTenant(): App\Models\Tenant
{
    return withAllModules(restaurant());
}

it('is an add-on: hidden/403 for a tenant whose plan lacks the HR module', function (): void {
    $tenant = restaurant(); // no plan features
    inPanel($tenant);

    expect(EmployeeResource::moduleOn('hr'))->toBeFalse()
        ->and(EmployeeResource::canViewAny())->toBeFalse();
    tenancy()->end();
    $this->actingAs($tenant->owner)->get(central("manage/{$tenant->slug}/hr/employees"))->assertForbidden();
})->group('browser');

it('owner manages employees; a cashier only gets self-service', function (): void {
    $tenant = hrTenant();
    inPanel($tenant);
    expect(EmployeeResource::canViewAny())->toBeTrue();

    $cashier = hrStaff($tenant, "cashier");
    inPanel($tenant, $cashier);
    expect(EmployeeResource::canViewAny())->toBeFalse()
        ->and($cashier->can('hrms.self.view'))->toBeTrue();

    tenancy()->end();
    $this->actingAs($cashier)->get(central("manage/{$tenant->slug}/hr/employees"))->assertForbidden();
})->group('browser');

it('scopes employees to the manager\'s branch', function (): void {
    $tenant = hrTenant();
    $owner = inPanel($tenant);
    $b1 = Branch::query()->firstOrFail();
    $b2 = new Branch;
    $b2->forceFill(['name' => 'North', 'slug' => 'north', 'timezone' => $b1->timezone, 'is_active' => true])->saveQuietly();
    $d1 = Department::query()->create(['branch_id' => $b1->id, 'name' => 'Front']);
    $d2 = Department::query()->create(['branch_id' => $b2->id, 'name' => 'Back']);
    $e1 = Employee::query()->create(['code' => Employee::nextCode(), 'branch_id' => $b1->id, 'department_id' => $d1->id, 'name' => 'Ana']);
    $e2 = Employee::query()->create(['code' => Employee::nextCode(), 'branch_id' => $b2->id, 'department_id' => $d2->id, 'name' => 'Ben']);

    // Owner sees both.
    expect(EmployeeResource::getEloquentQuery()->pluck('id')->all())->toContain($e1->id, $e2->id);

    // Manager scoped to branch 1 sees only branch-1 employees.
    $manager = hrStaff($tenant, "manager");
    membership($tenant, $manager)->forceFill(['branch_id' => $b1->id])->save();
    inPanel($tenant, $manager);
    $ids = EmployeeResource::getEloquentQuery()->pluck('id')->all();
    expect($ids)->toContain($e1->id)->not->toContain($e2->id);
})->group('browser');

it('masks bank/ID unless granted, and encrypts them at rest', function (): void {
    $tenant = hrTenant();
    inPanel($tenant);
    $branch = Branch::query()->firstOrFail();
    $employee = Employee::query()->create(['code' => Employee::nextCode(), 'branch_id' => $branch->id, 'name' => 'Cleo', 'account_number' => '12345678']);

    // Stored encrypted (ciphertext in the column, plaintext via the cast).
    $raw = \Illuminate\Support\Facades\DB::table('hr_employees')->where('id', $employee->id)->value('account_number');
    expect($raw)->not->toBe('12345678')
        ->and($employee->fresh()->account_number)->toBe('12345678');

    $manager = hrStaff($tenant, "manager");
    $accountant = hrStaff($tenant, "accountant");
    expect($manager->can('hrms.employees.view_bank'))->toBeFalse()
        ->and($accountant->can('hrms.employees.view_bank'))->toBeTrue();
})->group('browser');

it('creates, edits and deletes an employee with an auto code', function (): void {
    $tenant = hrTenant();
    inPanel($tenant);
    $branch = Branch::query()->firstOrFail();

    Livewire::test(ManageEmployees::class)
        ->callAction('create', ['code' => Employee::nextCode(), 'name' => 'Dara', 'branch_id' => $branch->id, 'employment_type' => 'full_time'])
        ->assertHasNoActionErrors();
    $employee = Employee::query()->where('name', 'Dara')->firstOrFail();
    expect($employee->code)->toStartWith('EMP');

    Livewire::test(ManageEmployees::class)->callTableAction('edit', $employee, ['name' => 'Dara K', 'employment_type' => 'part_time'])->assertHasNoTableActionErrors();
    expect($employee->fresh()->employment_type)->toBe('part_time');

    Livewire::test(ManageEmployees::class)->callTableAction('delete', $employee)->assertHasNoTableActionErrors();
    expect(Employee::query()->whereKey($employee->id)->exists())->toBeFalse();
})->group('browser');

it('renders the employee 360 page and mounts the create/edit forms', function (): void {
    $tenant = hrTenant();
    $owner = inPanel($tenant);
    $branch = Branch::query()->firstOrFail();
    $employee = Employee::query()->create(['code' => Employee::nextCode(), 'branch_id' => $branch->id, 'name' => 'Zoe']);

    // The forms build their schema (incl. the "Invite a login" hint action) without a missing-class crash.
    Livewire::test(ManageEmployees::class)->mountAction('create')->assertHasNoActionErrors();
    Livewire::test(ManageEmployees::class)->mountTableAction('edit', $employee)->assertHasNoTableActionErrors();

    // The 360° view page loads over HTTP.
    tenancy()->end();
    $this->actingAs($owner)->get(central("manage/{$tenant->slug}/hr/employees/{$employee->id}"))->assertOk();
})->group('browser');

it('imports employees from CSV with a dry-run then for real', function (): void {
    $tenant = hrTenant();
    inPanel($tenant);
    $path = tempnam(sys_get_temp_dir(), 'hr').'.csv';
    file_put_contents($path, "name,email,employment_type\nEve,eve@example.com,full_time\nFinn,,part_time\n,,\n");

    $dry = app(ImportEmployees::class)->handle($path, dryRun: true);
    expect($dry['total'])->toBe(3)->and($dry['valid'])->toBe(2)->and($dry['imported'])->toBe(0)
        ->and($dry['errors'])->toHaveCount(1)
        ->and(Employee::query()->count())->toBe(0);

    $real = app(ImportEmployees::class)->handle($path, dryRun: false);
    expect($real['imported'])->toBe(2)
        ->and(Employee::query()->pluck('name')->all())->toContain('Eve', 'Finn');
    @unlink($path);
})->group('browser');
