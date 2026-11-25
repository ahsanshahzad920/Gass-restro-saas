<?php

declare(strict_types=1);

use App\Exceptions\Tenancy\CrossTenantWrite;
use App\Exceptions\Tenancy\TenantContextMissing;
use App\Models\AddonGroup;
use App\Models\Customer;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->a = Tenant::factory()->create(['name' => 'Saffron Table']);
    $this->b = Tenant::factory()->create(['name' => 'Harbour Grill']);
    $this->itemA = $this->a->run(fn () => MenuItem::factory()->create());
    $this->itemB = $this->b->run(fn () => MenuItem::factory()->create());
});

it('refuses to query without an active tenant', function (): void {
    expect(fn () => MenuItem::query()->get())->toThrow(TenantContextMissing::class)
        ->and(fn () => MenuItem::query()->count())->toThrow(TenantContextMissing::class)
        ->and(fn () => $this->a->branches()->get())->toThrow(TenantContextMissing::class);
});

it('refuses to create without an active tenant', function (): void {
    expect(fn () => (new Customer(['name' => 'Nobody']))->save())->toThrow(TenantContextMissing::class);
});

it('returns only the rows of the active tenant', function (): void {
    $this->a->run(function (): void {
        expect(MenuItem::query()->pluck('id')->all())->toBe([$this->itemA->id])
            ->and(MenuItem::query()->find($this->itemB->id))->toBeNull()
            ->and((new MenuItem)->resolveRouteBinding($this->itemB->ulid))->toBeNull();
    });

    $this->b->run(fn () => expect(MenuItem::query()->pluck('id')->all())->toBe([$this->itemB->id]));
});

it('scopes mass updates and deletes', function (): void {
    $this->a->run(function (): void {
        expect(MenuItem::query()->update(['price_minor' => 1]))->toBe(1);
        MenuItem::query()->forceDelete();
    });

    $untouched = $this->b->run(fn () => MenuItem::query()->sole());

    expect($untouched->price_minor)->toBe($this->itemB->price_minor);
});

it('stamps the active tenant on new rows', function (): void {
    $category = $this->a->run(fn () => MenuCategory::factory()->create());

    expect($category->tenant_id)->toBe($this->a->id);
});

it('ignores a tenant_id smuggled in through mass assignment', function (): void {
    $this->a->run(function (): void {
        expect(fn () => Customer::query()->create(['name' => 'Mallory', 'tenant_id' => $this->b->id]))
            ->toThrow(MassAssignmentException::class);
    });
});

it('refuses to create, move, update or delete rows of another tenant', function (): void {
    $this->a->run(function (): void {
        expect(fn () => (new Customer)->forceFill(['name' => 'Mallory', 'tenant_id' => $this->b->id])->save())
            ->toThrow(CrossTenantWrite::class)
            ->and(fn () => $this->itemA->forceFill(['tenant_id' => $this->b->id])->save())
            ->toThrow(CrossTenantWrite::class)
            ->and(fn () => $this->itemB->update(['price_minor' => 1]))->toThrow(CrossTenantWrite::class)
            ->and(fn () => $this->itemB->delete())->toThrow(CrossTenantWrite::class);
    });
});

it('rejects cross-tenant references in the database itself', function (): void {
    // Bypasses Eloquent completely, as a buggy raw query would.
    expect(fn () => DB::table('menu_items')->where('id', $this->itemA->id)
        ->update(['menu_category_id' => $this->itemB->menu_category_id]))
        ->toThrow(QueryException::class, 'foreign key constraint fails');
});

it('rejects cross-tenant many-to-many links in the database itself', function (): void {
    $groupB = $this->b->run(fn () => AddonGroup::factory()->create());

    $this->a->run(function () use ($groupB): void {
        expect(fn () => $this->itemA->addonGroups()->attach($groupB->id))
            ->toThrow(QueryException::class, 'foreign key constraint fails');
    });
});

it('attaches, syncs and reads many-to-many links within a tenant', function (): void {
    $this->a->run(function (): void {
        $groups = AddonGroup::factory()->count(2)->create();

        $this->itemA->addonGroups()->sync([$groups[0]->id => ['sort' => 2], $groups[1]->id => ['sort' => 1]]);

        expect($this->itemA->addonGroups()->pluck('addon_groups.id')->all())->toBe([$groups[1]->id, $groups[0]->id])
            ->and(MenuItem::query()->with('addonGroups')->sole()->addonGroups)->toHaveCount(2)
            ->and(DB::table('addon_group_menu_item')->pluck('tenant_id')->unique()->all())->toBe([$this->a->id]);
    });
});

it('allows deliberate platform-level access', function (): void {
    expect(MenuItem::withoutTenancy()->count())->toBe(2);

    $item = MenuItem::withoutTenancy()->findOrFail($this->itemB->id);
    $item->update(['price_minor' => 1234]);

    expect(MenuItem::withoutTenancy()->findOrFail($this->itemB->id)->price_minor)->toBe(1234)
        ->and(MenuItem::withoutTenancy()->findOrFail($this->itemA->id)->price_minor)->toBe($this->itemA->price_minor);
});

it('keeps order numbers independent between tenants', function (): void {
    $this->a->run(fn () => Order::factory()->create(['number' => 1]));
    $this->b->run(fn () => Order::factory()->create(['number' => 1]));

    $this->a->run(function (): void {
        expect(fn () => Order::factory()->create(['number' => 1]))->toThrow(QueryException::class);
    });
});

it('scopes bulk deletes of trashed rows too', function (): void {
    $this->a->run(fn () => $this->itemA->delete());
    $this->b->run(fn () => $this->itemB->delete());

    $this->a->run(fn () => MenuItem::query()->onlyTrashed()->forceDelete());

    expect(MenuItem::withoutTenancy()->withTrashed()->pluck('id')->all())->toBe([$this->itemB->id]);
});

it('stamps and guards bulk inserts', function (): void {
    $row = ['ulid' => strtolower((string) str()->ulid()), 'name' => 'Guest'];

    expect(fn () => Customer::query()->insert($row))->toThrow(TenantContextMissing::class);

    $this->a->run(function () use ($row): void {
        Customer::query()->insert([$row]);

        expect(Customer::query()->sole()->tenant_id)->toBe($this->a->id)
            ->and(fn () => Customer::query()->insert(['tenant_id' => $this->b->id] + $row))->toThrow(CrossTenantWrite::class)
            ->and(fn () => Customer::query()->insertGetId(['tenant_id' => $this->b->id] + $row))->toThrow(CrossTenantWrite::class)
            ->and(fn () => Customer::query()->insertOrIgnore(['tenant_id' => $this->b->id] + $row))->toThrow(CrossTenantWrite::class);
    });
});

it('blocks builder methods that cannot be scoped', function (): void {
    $this->a->run(function (): void {
        expect(fn () => MenuItem::query()->upsert([['id' => $this->itemB->id, 'price_minor' => 1]], ['id']))->toThrow(LogicException::class)
            ->and(fn () => MenuItem::query()->insertUsing(['name'], 'select 1'))->toThrow(LogicException::class)
            ->and(fn () => MenuItem::query()->insertOrIgnoreUsing(['name'], 'select 1'))->toThrow(LogicException::class)
            ->and(fn () => MenuItem::query()->insertOrIgnoreReturning([]))->toThrow(LogicException::class)
            ->and(fn () => MenuItem::query()->truncate())->toThrow(LogicException::class);
    });
});
