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

// Regression: relationship() closures named $q got null (Filament injects by name or type), so the edit modal returned 500.
it('Products: create and edit actions open and save tax, Was price, badge, dietary tags and allergens', function (): void {
    $tenant = withAllModules(restaurant());
    inPanel($tenant);
    $category = MenuCategory::query()->create(['name' => ['en' => 'Grill'], 'is_active' => true]);
    $tax = \App\Models\Tax::query()->create(['name' => 'GST', 'rate' => '10.0000', 'is_active' => true]);
    $vegan = \App\Models\DietaryTag::query()->firstOrCreate(['key' => 'vegan'], ['name' => ['en' => 'Vegan']]);
    $nuts = \App\Models\Allergen::query()->firstOrCreate(['key' => 'nuts'], ['name' => ['en' => 'Nuts']]);

    Livewire::test(ManageProducts::class)->mountAction('create')->assertHasNoActionErrors();
    Livewire::test(ManageProducts::class)
        ->callAction('create', ['name' => ['en' => 'Suya beef skewers'], 'menu_category_id' => $category->id, 'price_minor' => '15.00', 'tax_id' => $tax->id])
        ->assertHasNoActionErrors();
    $item = MenuItem::query()->where('search_name', 'like', '%suya%')->firstOrFail();

    Livewire::test(ManageProducts::class)->mountTableAction('edit', $item)->assertHasNoTableActionErrors()->assertSee('Suya beef skewers');
    Livewire::test(ManageProducts::class)
        ->callTableAction('edit', $item, [
            'compare_at_minor' => '18.00', 'badge' => 'chef', 'tax_id' => $tax->id,
            'dietaryTags' => [$vegan->id], 'allergens' => [$nuts->id],
        ])->assertHasNoTableActionErrors();

    $item->refresh();
    expect($item->compare_at_minor)->toBe(1800)->and($item->badge)->toBe('chef')->and($item->tax_id)->toBe($tax->id)
        ->and($item->dietaryTags()->pluck('dietary_tags.id')->all())->toBe([$vegan->id])
        ->and($item->allergens()->pluck('allergens.id')->all())->toBe([$nuts->id]);
});
