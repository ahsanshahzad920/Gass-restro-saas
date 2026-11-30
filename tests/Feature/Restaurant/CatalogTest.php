<?php

declare(strict_types=1);

use App\Filament\Restaurant\Resources\CategoryResource\ManageCategories;
use App\Filament\Restaurant\Resources\MenuResource\ManageMenus;
use App\Filament\Restaurant\Resources\OptionGroupResource\ManageOptionGroups;
use App\Filament\Restaurant\Resources\ProductResource\ManageProducts;
use App\Models\AddonGroup;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\MenuItem;

it('Catalog: owner opens every screen, other restaurants stay hidden', function (): void {
    $other = withAllModules(restaurant('second-place'));
    $foreign = $other->run(function (): array {
        $category = MenuCategory::query()->create(['name' => ['en' => 'Theirs'], 'is_active' => true]);

        return [
            ManageMenus::class => [Menu::query()->create(['name' => ['en' => 'Their menu']])],
            ManageCategories::class => [$category],
            ManageProducts::class => [MenuItem::query()->create(['menu_category_id' => $category->id, 'name' => ['en' => 'Their dish'], 'price_minor' => 100])],
            ManageOptionGroups::class => [AddonGroup::query()->create(['name' => ['en' => 'Their options'], 'min_select' => 0, 'max_select' => 1])],
        ];
    });

    moduleSmoke(withAllModules(restaurant()), $other, ['menus', 'categories', 'products', 'options'], $foreign);
});
