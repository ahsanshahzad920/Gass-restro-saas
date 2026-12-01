<?php

declare(strict_types=1);

use App\Actions\Orders\PlaceOrder;
use App\Actions\Orders\TakePayment;
use App\Enums\OrderChannel;
use App\Enums\OrderType;
use App\Filament\Restaurant\Pages\Reports\GiftCardReports;
use App\Filament\Restaurant\Pages\Reports\InventoryReports;
use App\Filament\Restaurant\Pages\Reports\LoyaltyReports;
use App\Filament\Restaurant\Pages\Reports\PosReports;
use App\Filament\Restaurant\Pages\Reports\ReservationReports;
use App\Filament\Restaurant\Pages\Reports\SalesReports;
use App\Models\Branch;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Support\Growth\GiftCards;
use App\Support\Reports\Catalog;
use Livewire\Livewire;

it('ReportsCatalog: every report opens with data, others get 404', function (): void {
    $other = withAllModules(restaurant('second-place'));
    $tenant = withAllModules(restaurant());
    moduleSmoke($tenant, $other, ['reports/sales', 'reports/pos', 'reports/giftcards', 'reports/inventory', 'reports/loyalty', 'reports/reservations']);

    inPanel($tenant);
    $category = MenuCategory::query()->create(['name' => ['en' => 'Mains']]);
    $dish = MenuItem::query()->create(['menu_category_id' => $category->id, 'name' => ['en' => 'Jollof'], 'price_minor' => 2000, 'is_active' => true]);
    $order = app(PlaceOrder::class)->handle(Branch::query()->firstOrFail(), OrderType::Pickup, OrderChannel::Pos, [['menu_item_id' => $dish->id, 'quantity' => 1]]);
    app(TakePayment::class)->pay($order, 'card', 2000);
    app(GiftCards::class)->issue(5000);

    $pages = ['sales' => SalesReports::class, 'pos' => PosReports::class,
        'giftcards' => GiftCardReports::class, 'inventory' => InventoryReports::class,
        'loyalty' => LoyaltyReports::class, 'reservations' => ReservationReports::class];

    foreach ($pages as $group => $page) {
        $test = Livewire::test($page);
        foreach (array_keys(Catalog::group($group)) as $key) {
            $test->set('report', $key)->assertOk()->assertSee(Catalog::all()[$key]->title);
        }
    }

    expect(count(Catalog::all()))->toBeGreaterThanOrEqual(50);
});
