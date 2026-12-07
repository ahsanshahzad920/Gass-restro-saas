<?php

declare(strict_types=1);

use App\Actions\Orders\PlaceOrder;
use App\Actions\Pos\RegisterSessions;
use App\Enums\OrderChannel;
use App\Enums\OrderType;
use App\Filament\Restaurant\Pages\Pos;
use App\Models\Branch;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\PlatformBackup;
use App\Models\Register;
use App\Models\User;
use App\Support\Settings\TenantSettings;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

it('BackupsPosLeftovers: only the super admin sees platform backups, and a damaged file is never restored', function (): void {
    $this->seed(DatabaseSeeder::class);
    $tenant = withAllModules(restaurant());
    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($tenant->owner)->get(central('admin/tools/backups'))->assertForbidden();
    $this->actingAs($admin)->get(central('admin/tools/backups'))->assertOk();

    Storage::fake('local');
    Storage::disk('local')->put('backups/test.zip', 'not the original');
    $backup = PlatformBackup::query()->create(['disk' => 'local', 'path' => 'backups/test.zip', 'size' => 16, 'sha256' => str_repeat('a', 64), 'kind' => 'manual']);

    $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])
        ->post(central("admin/tools/backups/{$backup->id}/restore"), ['password' => 'password', 'confirm' => 'RESTORE'])->assertRedirect();
    expect($backup->fresh()->restored_at)->toBeNull();
});

it('BackupsPosLeftovers: adds a round to a sent order, splits by item, and shows the customer display', function (): void {
    $tenant = withAllModules(restaurant());
    $owner = inPanel($tenant);
    $branch = Branch::query()->firstOrFail();
    app(TenantSettings::class)->set('pos.require_pin', false, $branch);
    $register = Register::query()->create(['branch_id' => $branch->id, 'name' => 'Front']);
    app(RegisterSessions::class)->open($register, 0, $owner);
    $category = MenuCategory::query()->create(['name' => ['en' => 'Mains'], 'is_active' => true]);
    $menu = Menu::query()->create(['name' => ['en' => 'All day']]);
    $menu->categories()->sync([$category->id]);
    $dish = MenuItem::query()->create(['menu_category_id' => $category->id, 'name' => ['en' => 'Jollof'], 'price_minor' => 2000, 'is_active' => true]);
    $order = app(PlaceOrder::class)->handle($branch, OrderType::Collection, OrderChannel::Pos, [['menu_item_id' => $dish->id, 'quantity' => 1]]);

    Livewire::test(Pos::class)
        ->call('selectOrder', $order->id)
        ->call('add', $dish->id)
        ->call('send')
        ->set('splitItems', [(string) $order->items()->first()->id])
        ->assertSet('payAmount', '20.00');

    $order->refresh();
    expect($order->total_minor)->toBe(4000)->and($order->items()->max('batch'))->toBe(2)->and($order->type)->toBe(OrderType::Collection);

    $this->get(central("manage/{$tenant->slug}/pos/customer-display?register={$register->id}"))->assertOk();
    expect($tenant->run(fn () => Order::query()->count()))->toBe(1);
});
