<?php

declare(strict_types=1);

use App\Filament\Restaurant\Resources\OnlineMenuResource\ManageOnlineMenus;
use App\Models\Branch;
use App\Models\DiningTable;
use App\Models\Menu;
use App\Models\OnlineMenu;

it('OnlineMenus: owner opens the screen, others get 404, the public address and table QR work', function (): void {
    $other = withAllModules(restaurant('second-place'));
    $theirs = $other->run(fn () => OnlineMenu::query()->create(['menu_id' => Menu::query()->create(['name' => ['en' => 'Theirs']])->id, 'name' => 'Theirs', 'slug' => 'theirs']));
    $tenant = withAllModules(restaurant());
    moduleSmoke($tenant, $other, ['online-menus'], [ManageOnlineMenus::class => [$theirs]]);

    [$table] = $tenant->run(function (): array {
        OnlineMenu::query()->create(['menu_id' => Menu::query()->create(['name' => ['en' => 'All day']])->id, 'name' => 'All day', 'slug' => 'all-day', 'is_default' => true]);

        return [DiningTable::query()->create(['branch_id' => Branch::query()->value('id'), 'name' => 'T1', 'seats' => 2])];
    });

    $this->get(site($tenant, 'menu/all-day'))->assertRedirect(site($tenant, 'menu')); // the default online menu lives at /menu
    $this->get(site($tenant, 'menu/theirs'))->assertNotFound();
    $this->get(site($tenant, 't/'.$table->qr_token))->assertRedirectContains('menu?table='.$table->qr_token);
});
