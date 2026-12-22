<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Livewire\Livewire;

/*
 * #18 Create → edit → delete, through the real Filament forms/actions, for every restaurant resource
 * that offers a create button. One tenant is seeded once; each resource is exercised in turn and its
 * result recorded, so the run prints a full resource → create/edit/delete table.
 *
 * Resources that are intentionally read-only (orders, payments, register sessions, stock/loyalty/gift
 * ledgers, contact messages, subscribers, print jobs) are not listed — they have no create flow.
 * Staff (invite), gift-card batches (bulk generate) and table merges (floor action) are created through
 * their own actions, covered elsewhere, and are reported as N/A here.
 */

/** Resolve a resource's index page class. */
function pageOf(string $resource): string
{
    $pages = $resource::getPages();

    return ($pages['index'] ?? reset($pages))->getPage();
}

it('creates, edits and deletes every creatable resource', function (): void {
    $tenant = withAllModules(restaurant());
    $owner = inPanel($tenant);

    // ---- Shared parent records ----
    $branch = \App\Models\Branch::query()->firstOrFail();
    $branch->forceFill(['latitude' => -37.81, 'longitude' => 144.96])->save(); // for radius delivery zones
    $branch2 = new \App\Models\Branch;
    $branch2->forceFill(['name' => 'Second', 'slug' => 'second', 'timezone' => $branch->timezone, 'is_active' => true])->saveQuietly();
    $unit = \App\Models\Unit::query()->create(['name' => 'Gram', 'symbol' => 'g', 'factor' => 1]);
    $ingredient = \App\Models\Ingredient::query()->create(['name' => 'Rice', 'unit_id' => $unit->id, 'reorder_level' => 5]);
    $category = \App\Models\MenuCategory::query()->create(['name' => ['en' => 'Grill'], 'is_active' => true]);
    $menu = \App\Models\Menu::query()->create(['name' => ['en' => 'All day'], 'is_active' => true, 'is_online' => true]);
    $menu->categories()->sync([$category->id]);
    $item = \App\Models\MenuItem::query()->create(['menu_category_id' => $category->id, 'name' => ['en' => 'Jollof'], 'price_minor' => 1000, 'is_active' => true]);
    $program = \App\Models\LoyaltyProgram::query()->create(['name' => 'Rewards', 'points_per_unit' => 1, 'is_active' => true]);
    $supplier = \App\Models\Supplier::query()->create(['name' => 'ACME']);
    $floor = \App\Models\Floor::query()->create(['branch_id' => $branch->id, 'name' => 'Ground']);
    $zone = \App\Models\DiningArea::query()->create(['branch_id' => $branch->id, 'floor_id' => $floor->id, 'name' => 'Window']);
    $table = \App\Models\DiningTable::query()->create(['branch_id' => $branch->id, 'dining_area_id' => $zone->id, 'name' => 'T9', 'seats' => 4]);
    $postCat = \App\Models\SitePostCategory::query()->create(['name' => ['en' => 'News'], 'slug' => 'news']);
    $agent = new \App\Models\PrintAgent;
    $agent->forceFill(['branch_id' => $branch->id, 'name' => 'Till agent', 'token_hash' => hash('sha256', 'agent-token')])->save();
    $future = \Carbon\CarbonImmutable::now($branch->timezone ?? 'UTC')->addDay()->setTime(12, 0)->utc();

    $R = fn (string $n): string => "App\\Filament\\Restaurant\\Resources\\{$n}Resource";
    $M = fn (string $n): string => "App\\Models\\{$n}";

    // ---- The matrix: [resource, model, create data, edit data, edit check] ----
    $cases = [
        ['Unit', 'Unit', ['name' => 'Kilo', 'symbol' => 'kgx', 'factor' => '1'], ['symbol' => 'kg2'], fn ($r) => $r->symbol === 'kg2'],
        ['Supplier', 'Supplier', ['name' => 'Fresh Co'], ['phone' => '0400111222'], fn ($r) => $r->phone === '0400111222'],
        ['Tax', 'Tax', ['name' => 'GSTX', 'rate' => '10'], ['rate' => '12'], fn ($r) => (float) $r->rate === 12.0],
        ['Reason', 'Reason', ['type' => 'cancel', 'label' => ['en' => 'Walk out']], ['label' => ['en' => 'Left early']], fn ($r) => str_contains(json_encode($r->label), 'Left')],
        ['Category', 'MenuCategory', ['name' => ['en' => 'Sides']], ['is_active' => false], fn ($r) => $r->is_active === false],
        ['Customer', 'Customer', ['name' => 'Ada Lovelace'], ['phone' => '0400999888'], fn ($r) => $r->phone === '0400999888'],
        ['Floor', 'Floor', ['name' => 'Rooftop'], ['name' => 'Roof'], fn ($r) => $r->name === 'Roof'],
        ['Zone', 'DiningArea', ['branch_id' => $branch->id, 'name' => 'Patio'], ['name' => 'Terrace'], fn ($r) => $r->name === 'Terrace'],
        ['Table', 'DiningTable', ['dining_area_id' => $zone->id, 'name' => 'T10', 'seats' => '2', 'shape' => 'square'], ['seats' => '6'], fn ($r) => (int) $r->seats === 6],
        ['TableBlock', 'TableBlock', ['dining_table_id' => $table->id, 'reason' => 'Service', 'starts_at' => $future, 'ends_at' => $future->addHour()], ['reason' => 'Private'], fn ($r) => $r->reason === 'Private'],
        ['DeliveryZone', 'DeliveryZone', ['name' => 'North', 'branch_id' => $branch->id, 'type' => 'radius', 'radius_meters' => '5000', 'eta_minutes' => '30'], ['eta_minutes' => '40'], fn ($r) => (int) $r->eta_minutes === 40],
        ['Ingredient', 'Ingredient', ['name' => 'Beans', 'unit_id' => $unit->id, 'reorder_level' => '3'], ['reorder_level' => '7'], fn ($r) => (float) $r->reorder_level === 7.0],
        ['Register', 'Register', ['name' => 'Till 2'], ['name' => 'Till 3'], fn ($r) => $r->name === 'Till 3'],
        ['Menu', 'Menu', ['name' => ['en' => 'Brunch']], ['is_active' => false], fn ($r) => $r->is_active === false],
        ['OnlineMenu', 'OnlineMenu', ['name' => 'Delivery', 'menu_id' => $menu->id, 'slug' => 'delivery-x'], ['is_active' => false], fn ($r) => $r->is_active === false],
        ['LoyaltyProgram', 'LoyaltyProgram', ['name' => 'Club', 'points_per_unit' => '2'], ['is_active' => false], fn ($r) => $r->is_active === false],
        ['LoyaltyTier', 'LoyaltyTier', ['loyalty_program_id' => $program->id, 'name' => 'Gold', 'min_points' => '100', 'multiplier' => '1.5'], ['min_points' => '200'], fn ($r) => (int) $r->min_points === 200],
        ['LoyaltyReward', 'LoyaltyReward', ['loyalty_program_id' => $program->id, 'name' => 'Free coffee', 'type' => 'amount', 'points_cost' => '100', 'value' => '500'], ['points_cost' => '150'], fn ($r) => (int) $r->points_cost === 150],
        ['LoyaltyPromotion', 'LoyaltyPromotion', ['loyalty_program_id' => $program->id, 'name' => 'Double', 'type' => 'multiplier', 'value' => '2'], ['value' => '3'], fn ($r) => (float) $r->value === 3.0],
        ['Discount', 'Coupon', ['name' => 'Staff', 'type' => 'percentage', 'percent' => '10'], ['percent' => '15'], fn ($r) => (float) $r->percent === 15.0],
        ['Voucher', 'Coupon', ['name' => 'Launch', 'code' => 'LAUNCHX', 'type' => 'percentage', 'percent' => '10'], ['percent' => '20'], fn ($r) => (float) $r->percent === 20.0],
        ['Promotion', 'Coupon', ['name' => 'Happy hour', 'type' => 'percentage', 'percent' => '10'], ['percent' => '25'], fn ($r) => (float) $r->percent === 25.0],
        ['Reservation', 'Reservation', ['starts_at' => $future, 'party_size' => '2', 'name' => 'Guest', 'phone' => '0400000000', 'status' => 'confirmed'], ['party_size' => '4'], fn ($r) => (int) $r->party_size === 4],
        ['Waitlist', 'WaitlistEntry', ['name' => 'Queue', 'party_size' => '3'], ['party_size' => '5'], fn ($r) => (int) $r->party_size === 5],
        ['PrintAgent', 'PrintAgent', ['name' => 'Agent 2'], ['name' => 'Agent 3'], fn ($r) => $r->name === 'Agent 3'],
        ['GiftCardBatch', 'GiftCardBatch', ['name' => 'Promo cards', 'prefix' => 'PRX', 'quantity' => '3', 'value_minor' => '10.00'], ['name' => 'Promo set'], fn ($r) => $r->name === 'Promo set'],
        ['WebsiteFaq', 'SiteBlock', ['title' => ['en' => 'Hours?'], 'body' => ['en' => 'Noon to late']], ['is_visible' => false], fn ($r) => $r->is_visible === false],
        ['WebsiteTestimonial', 'SiteBlock', ['title' => ['en' => 'Lola'], 'body' => ['en' => 'Lovely']], ['is_visible' => false], fn ($r) => $r->is_visible === false],
        ['TeamMember', 'SiteBlock', ['title' => ['en' => 'Sam'], 'subtitle' => ['en' => 'Chef']], ['is_visible' => false], fn ($r) => $r->is_visible === false],
        ['HeroSlide', 'SiteBlock', ['title' => ['en' => 'Welcome']], ['is_visible' => false], fn ($r) => $r->is_visible === false],
        ['PromoBanner', 'SiteBlock', ['title' => ['en' => 'Sale']], ['is_visible' => false], fn ($r) => $r->is_visible === false],
        ['WebsitePostCategory', 'SitePostCategory', ['name' => ['en' => 'Events'], 'slug' => 'events-x'], ['slug' => 'events-y'], fn ($r) => $r->slug === 'events-y'],
        ['WebsitePost', 'SitePost', ['title' => ['en' => 'Opening'], 'slug' => 'opening-x', 'site_post_category_id' => $postCat->id], ['slug' => 'opening-y'], fn ($r) => $r->slug === 'opening-y'],
        ['WebsitePage', 'TenantPage', ['title' => ['en' => 'About us'], 'slug' => 'about-x'], ['slug' => 'about-y'], fn ($r) => $r->slug === 'about-y'],
        ['Purchase', 'Purchase', ['supplier_id' => $supplier->id, 'lines' => [['ingredient_id' => $ingredient->id, 'quantity' => '10', 'unit_cost_minor' => '200']]], null, null],
        ['StockTransfer', 'StockTransfer', ['from_branch_id' => $branch->id, 'to_branch_id' => $branch2->id, 'lines' => [['ingredient_id' => $ingredient->id, 'quantity' => '4']]], null, null],
        ['Recipe', 'RecipeLine', ['for' => 'product', 'menu_item_id' => $item->id, 'ingredient_id' => $ingredient->id, 'quantity' => '0.5'], ['quantity' => '0.75'], fn ($r) => (float) $r->quantity === 0.75],
        ['OptionGroup', 'AddonGroup', ['name' => ['en' => 'Size'], 'internal_name' => 'size-x', 'min_select' => '0', 'max_select' => '1', 'addons' => [['name' => ['en' => 'Large'], 'price_minor' => '2.00', 'max_quantity' => '1', 'is_active' => true]]], ['internal_name' => 'size-y'], fn ($r) => $r->internal_name === 'size-y'],
        ['Printer', 'Printer', ['name' => 'Kitchen', 'print_agent_id' => $agent->id, 'type' => 'kitchen', 'connection' => 'network', 'host' => '10.0.0.5', 'port' => '9100', 'paper_mm' => '80'], ['name' => 'Kitchen 2'], fn ($r) => $r->name === 'Kitchen 2'],
    ];

    $results = [];
    foreach ($cases as [$resName, $modelName, $create, $edit, $check]) {
        $page = pageOf($R($resName));
        $model = $M($modelName);
        try {
            $before = $model::query()->count();
            Livewire::test($page)->callAction('create', $create)->assertHasNoActionErrors();
            expect($model::query()->count())->toBe($before + 1);
            $record = $model::query()->latest('id')->firstOrFail();

            $editResult = 'n/a';
            if ($edit !== null) {
                try {
                    Livewire::test($page)->callTableAction('edit', $record, $edit)->assertHasNoTableActionErrors();
                    expect($check($record->refresh()))->toBeTrue();
                    $editResult = '✅';
                } catch (\Throwable $e) {
                    $editResult = str_contains($e->getMessage(), 'not found on table') ? 'n/a (no edit action)' : throw $e;
                }
            }

            $deleteResult = '✅';
            try {
                Livewire::test($page)->callTableAction('delete', $record)->assertHasNoTableActionErrors();
                expect($model::query()->whereKey($record->getKey())->exists())->toBeFalse();
            } catch (\Throwable $e) {
                $deleteResult = str_contains($e->getMessage(), 'not found on table') ? 'n/a (no delete action)' : throw $e;
            }

            $results[$resName] = "create ✅  edit {$editResult}  delete {$deleteResult}";
        } catch (\Throwable $e) {
            $results[$resName] = '❌ '.\Illuminate\Support\Str::of($e->getMessage())->limit(160)->toString();
        }
    }

    ksort($results);
    dump($results);

    $failed = collect($results)->filter(fn ($v) => str_contains($v, '❌'));
    expect($failed->all())->toBe([]);
})->group('browser');
