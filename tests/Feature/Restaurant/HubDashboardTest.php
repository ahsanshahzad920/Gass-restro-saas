<?php

declare(strict_types=1);

use App\Filament\Restaurant\Pages\Hub;
use App\Models\DashboardLayout;
use App\Support\Dashboard\DashboardFilters;
use Livewire\Livewire;

it('HubDashboard: owner opens it, others get 404, the layout is saved per person', function (): void {
    $other = withAllModules(restaurant('second-place'));
    $tenant = withAllModules(restaurant());
    moduleSmoke($tenant, $other, ['hub']);

    inPanel($tenant);
    $page = Livewire::test(Hub::class)->assertSee(__('Total sales'));
    foreach (array_keys(DashboardFilters::PRESETS) as $i) {
        $page->set('preset', DashboardFilters::PRESETS[$i])->assertOk();
    }
    $page->call('toggle', 'sales_by_hour')->call('reorder', ['total_orders', 'total_sales']);

    $layout = DashboardLayout::query()->sole()->widgets;
    expect($layout[0]['key'])->toBe('total_orders')
        ->and(collect($layout)->firstWhere('key', 'sales_by_hour')['visible'])->toBeTrue();

    $page->call('resetLayout');
    expect(DashboardLayout::query()->count())->toBe(0);
});
