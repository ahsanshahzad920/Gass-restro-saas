<?php

declare(strict_types=1);

use App\Enums\CouponType;
use App\Filament\Restaurant\Pages\Pos;
use App\Models\Coupon;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Branch;
use App\Models\Register;
use App\Support\Settings\TenantSettings;
use Livewire\Livewire;

/*
 * A code entered at the POS must always report its result — the discount, or the reason it cannot
 * apply (invalid, online-only, etc.). It used to do nothing at all: preview() swallowed the reason.
 */

function voucherFixture(): MenuItem
{
    $tenant = withAllModules(restaurant());
    inPanel($tenant);
    $branch = Branch::query()->firstOrFail();
    app(TenantSettings::class)->set('pos.require_pin', false, $branch);
    Register::query()->create(['branch_id' => $branch->id, 'name' => 'Front']);
    $category = MenuCategory::query()->create(['name' => ['en' => 'Mains'], 'is_active' => true]);
    $menu = Menu::query()->create(['name' => ['en' => 'All day']]);
    $menu->categories()->sync([$category->id]);

    return MenuItem::query()->create(['menu_category_id' => $category->id, 'name' => ['en' => 'Jollof'], 'price_minor' => 2000, 'is_active' => true]);
}

it('explains an unknown code instead of doing nothing', function (): void {
    $dish = voucherFixture();

    $c = Livewire::test(Pos::class)->set('orderType', 'pickup')->call('add', $dish->id)->set('code', 'NOPE');

    expect($c->instance()->codeError())->not->toBeNull()
        ->and($c->instance()->codeApplied())->toBeFalse();
})->group('browser');

it('tells the cashier when a code is online-only', function (): void {
    $dish = voucherFixture();
    Coupon::query()->create(['kind' => 'voucher', 'code' => 'KARIBU', 'name' => 'First order', 'type' => CouponType::Percentage, 'percent' => 10, 'is_active' => true, 'order_types' => ['website']]);

    $c = Livewire::test(Pos::class)->set('orderType', 'pickup')->call('add', $dish->id)->set('code', 'KARIBU');

    expect($c->instance()->codeError())->toContain('kind of order')
        ->and($c->instance()->codeApplied())->toBeFalse();
})->group('browser');

it('applies a valid POS voucher and reports it', function (): void {
    $dish = voucherFixture();
    Coupon::query()->create(['kind' => 'voucher', 'code' => 'TENOFF', 'name' => 'Ten off', 'type' => CouponType::Percentage, 'percent' => 10, 'is_active' => true]);

    $c = Livewire::test(Pos::class)->set('orderType', 'pickup')->call('add', $dish->id)->set('code', 'TENOFF');

    expect($c->instance()->codeError())->toBeNull()
        ->and($c->instance()->codeApplied())->toBeTrue()
        ->and($c->instance()->preview())->toBe(200); // 10% of $20.00
})->group('browser');
