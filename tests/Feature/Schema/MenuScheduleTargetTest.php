<?php

declare(strict_types=1);

use App\Models\MenuItem;
use App\Models\MenuSchedule;
use App\Models\Tenant;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create();
    tenancy()->initialize($this->tenant);
    $this->item = MenuItem::factory()->create();
    $this->times = ['weekdays' => [1, 2], 'starts_at' => '08:00', 'ends_at' => '11:00'];
});

it('accepts a schedule for exactly one target', function (): void {
    MenuSchedule::query()->create($this->times + ['menu_item_id' => $this->item->id]);
    MenuSchedule::query()->create($this->times + ['menu_category_id' => $this->item->menu_category_id]);

    expect(MenuSchedule::query()->count())->toBe(2);
});

it('rejects no target or both targets in the model', function (): void {
    expect(fn () => MenuSchedule::query()->create($this->times))->toThrow(ValidationException::class)
        ->and(fn () => MenuSchedule::query()->create($this->times + [
            'menu_item_id' => $this->item->id, 'menu_category_id' => $this->item->menu_category_id,
        ]))->toThrow(ValidationException::class);
});

it('rejects no target or both targets in the database', function (): void {
    $row = ['weekdays' => '[1]', 'tenant_id' => $this->tenant->id] + $this->times;

    expect(fn () => DB::table('menu_schedules')->insert($row))->toThrow(QueryException::class, 'menu_schedules_one_target')
        ->and(fn () => DB::table('menu_schedules')->insert($row + [
            'menu_item_id' => $this->item->id, 'menu_category_id' => $this->item->menu_category_id,
        ]))->toThrow(QueryException::class, 'menu_schedules_one_target');
});

it('still cascades when a menu item is purged', function (): void {
    MenuSchedule::query()->create($this->times + ['menu_item_id' => $this->item->id]);
    $this->item->forceDelete();

    expect(MenuSchedule::query()->count())->toBe(0);
});
