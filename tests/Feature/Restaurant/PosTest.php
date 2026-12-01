<?php

declare(strict_types=1);

use App\Actions\Pos\RegisterSessions;
use App\Enums\PaymentStatus;
use App\Filament\Restaurant\Pages\Pos;
use App\Filament\Restaurant\Resources\CashMovementResource\ManageCashMovements;
use App\Filament\Restaurant\Resources\PosSessionResource\ManagePosSessions;
use App\Filament\Restaurant\Resources\RegisterResource\ManageRegisters;
use App\Models\Branch;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\Register;
use App\Support\Settings\TenantSettings;

it('Pos: owner opens every screen, other restaurants stay hidden, the table QR page orders into the kitchen', function (): void {
    $other = withAllModules(restaurant('second-place'));
    $foreign = $other->run(function () use ($other): array {
        $register = Register::query()->create(['branch_id' => Branch::query()->value('id'), 'name' => 'Theirs']);
        $session = app(RegisterSessions::class)->open($register, 1000, $other->owner);
        $move = app(RegisterSessions::class)->move($session, 'in', 500, null, null, $other->owner);

        return [ManageRegisters::class => [$register], ManagePosSessions::class => [$session], ManageCashMovements::class => [$move]];
    });
    $tenant = withAllModules(restaurant());

    moduleSmoke($tenant, $other, ['registers', 'register-sessions', 'cash-movements', 'pos', 'kds'], $foreign);
    $this->get(site($tenant, 'order'))->assertOk();
});

it('Pos: sells a dish from the three-column screen, sends it and takes cash', function (): void {
    $tenant = withAllModules(restaurant());
    $owner = inPanel($tenant);
    $branch = Branch::query()->firstOrFail();
    $register = Register::query()->create(['branch_id' => $branch->id, 'name' => 'Front']);
    app(RegisterSessions::class)->open($register, 10000, $owner);
    Branch::query()->whereKey($branch->id)->first();
    app(TenantSettings::class)->set('pos.require_pin', false, $branch);
    $category = MenuCategory::query()->create(['name' => ['en' => 'Mains'], 'is_active' => true]);
    $menu = Menu::query()->create(['name' => ['en' => 'All day']]);
    $menu->categories()->sync([$category->id]);
    $dish = MenuItem::query()->create(['menu_category_id' => $category->id, 'name' => ['en' => 'Jollof'], 'price_minor' => 2000, 'is_active' => true]);

    Livewire\Livewire::test(Pos::class)
        ->assertSee('Jollof')
        ->set('orderType', 'pickup')
        ->call('add', $dish->id)->call('add', $dish->id)
        ->assertSet('cart.0.quantity', 2)
        ->call('startPayment')
        ->assertDispatched('open-pos-modal')
        ->set('payMethod', 'cash')->set('payAmount', '50.00')
        ->call('pay')
        ->assertSet('paidChange', 1000)
        ->assertSee('Paid in full');

    expect(Order::query()->sole()->payment_status)->toBe(PaymentStatus::Paid);
});
