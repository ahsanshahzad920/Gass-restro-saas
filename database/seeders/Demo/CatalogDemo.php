<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Models\Addon;
use App\Models\AddonGroup;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Tax;

/** An original West and East African menu for Baobab Table. Prices in AUD cents, GST included. */
final class CatalogDemo
{
    public static function run(): void
    {
        if (MenuItem::query()->exists()) {
            self::menus(MenuCategory::query()->orderBy('sort')->pluck('id')->all());

            return;
        }

        $gst = Tax::query()->where('name', 'GST')->value('id');

        $spice = AddonGroup::query()->create(['name' => ['en' => 'Spice level', 'ar' => 'درجة الحرارة', 'ur' => 'مرچ'], 'internal_name' => 'Spice', 'min_select' => 1, 'max_select' => 1, 'is_active' => true]);
        foreach ([['Mild', 0], ['Medium', 0], ['Hot', 0], ['Very hot', 100]] as $i => [$name, $price]) {
            Addon::query()->create(['addon_group_id' => $spice->id, 'name' => ['en' => $name], 'price_minor' => $price, 'max_quantity' => 1, 'is_active' => true, 'sort' => $i]);
        }

        $sides = AddonGroup::query()->create(['name' => ['en' => 'Add a side'], 'internal_name' => 'Sides', 'min_select' => 0, 'max_select' => 3, 'is_active' => true]);
        foreach ([['Fried plantain', 550], ['Jollof rice', 650], ['Kachumbari salad', 500], ['Extra injera', 300]] as $i => [$name, $price]) {
            Addon::query()->create(['addon_group_id' => $sides->id, 'name' => ['en' => $name], 'price_minor' => $price, 'max_quantity' => 2, 'is_active' => true, 'sort' => $i]);
        }

        $menu = [
            'Small plates' => [
                ['Suya beef skewers', 'Charred beef with yaji spice and red onion', 1600, 'grill', [$spice]],
                ['Puff-puff', 'Sweet fried dough with chilli honey', 1100, 'fryer', []],
                ['Samosas, three', 'Spiced lamb in crisp pastry, tamarind dip', 1250, 'fryer', []],
            ],
            'Big plates' => [
                ['Jollof rice with chicken', 'Smoky tomato rice, grilled thigh, plantain', 2850, 'grill', [$spice, $sides]],
                ['Doro wat', 'Slow chicken and egg stew on injera', 3100, 'stove', [$spice, $sides]],
                ['Egusi with pounded yam', 'Melon seed and spinach stew', 2700, 'stove', [$spice]],
                ['Nyama choma platter', 'Grilled goat, ugali, kachumbari', 3600, 'grill', [$spice, $sides]],
                ['Bunny chow', 'Bean curry in a hollow loaf', 2400, 'stove', [$spice]],
            ],
            'From the coals' => [
                ['Peri-peri half chicken', 'Lemon, garlic and bird\'s eye chilli', 3200, 'grill', [$spice, $sides]],
                ['Grilled tilapia', 'Whole fish, pepper sauce, banku', 3400, 'grill', [$spice]],
            ],
            'Drinks' => [
                ['Hibiscus cooler', 'Sobolo with ginger and pineapple', 750, 'bar', []],
                ['Ginger beer', 'House-brewed, fiery', 700, 'bar', []],
                ['Rooibos iced tea', 'Honey and lemon', 650, 'bar', []],
            ],
            'Sweet' => [
                ['Malva pudding', 'Apricot sponge with custard', 1300, 'pastry', []],
                ['Coconut chin-chin', 'Crunchy bites to share', 900, 'pastry', []],
            ],
        ];

        $categories = [];
        $sort = 0;
        foreach ($menu as $category => $items) {
            $c = MenuCategory::query()->create(['name' => ['en' => $category], 'is_active' => true, 'sort' => $sort++]);
            $categories[] = $c->id;

            foreach ($items as $i => [$name, $description, $price, $station, $groups]) {
                $item = MenuItem::query()->create([
                    'menu_category_id' => $c->id, 'tax_id' => $gst, 'name' => ['en' => $name], 'description' => ['en' => $description],
                    'price_minor' => $price, 'cost_minor' => (int) round($price * 0.32), 'prep_minutes' => 12, 'kitchen_station' => $station,
                    'is_active' => true, 'sort' => $i,
                ]);
                $item->addonGroups()->sync(array_map(fn (AddonGroup $g) => $g->id, $groups));
            }
        }

        self::menus($categories);
    }

    /** @param list<int> $categories */
    private static function menus(array $categories): void
    {
        if (Menu::query()->exists()) {
            return;
        }

        $allDay = Menu::query()->create(['name' => ['en' => 'All day'], 'is_online' => true, 'is_pos' => true, 'is_active' => true, 'sort' => 0]);
        $allDay->categories()->sync($categories);

        $late = Menu::query()->create(['name' => ['en' => 'Late night'], 'is_online' => true, 'is_pos' => true, 'is_active' => true, 'sort' => 1]);
        $late->categories()->sync(array_slice($categories, 0, 1));
        $late->hours()->create(['weekdays' => [5, 6], 'starts_at' => '22:00', 'ends_at' => '02:00']);
    }
}
