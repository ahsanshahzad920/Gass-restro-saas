<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Models\Addon;
use App\Models\AddonGroup;
use App\Models\Allergen;
use App\Models\Branch;
use App\Models\DietaryTag;
use App\Models\GalleryImage;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\OnlineMenu;
use App\Models\OpeningHour;
use App\Models\SiteBlock;
use App\Models\SitePost;
use App\Models\SitePostCategory;
use App\Models\TenantSite;
use Illuminate\Support\Str;

/**
 * One demo restaurant per website theme, with a realistic menu (no brand names), dietary and
 * allergen tags, add-on groups (build your own, make it a meal), hours, reviews and story.
 * Photos come from `php artisan website:demo-images {theme}`.
 */
final class ThemeDemo
{
    /** @return array<string, array<string, mixed>> */
    public static function specs(): array
    {
        return [
            'saffron-house' => [
                'theme' => 'heritage',
                'site' => [
                    'tagline' => 'Slow-cooked Indian and West African cooking in the heart of Surry Hills',
                    'about' => "Saffron House began as a family stall at weekend markets. Today our kitchen still grinds every spice blend in-house, slow-cooks the nihari overnight and fires naan to order in the tandoor.\n\nWe cook halal, we cook for sharing, and we keep the recipes our grandparents taught us.",
                    'settings' => ['google_rating' => '4.8', 'google_reviews' => '1240', 'pickup_minutes' => '20', 'story_title' => 'Recipes carried across three generations',
                        'story_1' => 'Family recipes since 1998', 'story_2' => 'Spices ground in-house every week', 'story_3' => 'Halal certified kitchen',
                        'catering_title' => 'Catering & events', 'catering_text' => 'From office lunches to wedding feasts for 300: tell us the date and we will build the menu.',
                        'phone' => '+61 2 9000 2211', 'email' => 'hello@saffronhouse.example', 'address' => '48 Crown St, Surry Hills NSW 2010', 'map_query' => 'Crown St, Surry Hills NSW',
                        'seo_title' => 'Saffron House · Indian & West African kitchen, Surry Hills', 'seo_description' => 'Biryani, butter chicken, nihari, jollof and suya. Order pickup online or book a table in Surry Hills.'],
                ],
                'hours' => [[2, '11:30', '22:00'], [3, '11:30', '22:00'], [4, '11:30', '22:00'], [5, '11:30', '23:00'], [6, '11:00', '23:00'], [7, '11:00', '21:30']],
                'groups' => [],
                'menu' => [
                    'Biryani' => [
                        ['Chicken Dum Biryani', 'Basmati layered with saffron, fried onions and bone-in chicken, sealed and slow-cooked', 2890, ['spice' => 2, 'halal' => true, 'serves' => 1, 'featured' => true, 'veg' => false, 'allergens' => ['dairy']]],
                        ['Vegetable Biryani', 'Seasonal vegetables, mint and saffron rice with raita', 2390, ['spice' => 1, 'veg' => true, 'diet' => ['vegetarian'], 'allergens' => ['dairy', 'nuts']]],
                    ],
                    'Curry' => [
                        ['Butter Chicken', 'Tandoor-smoked chicken in a silky tomato, butter and fenugreek sauce', 2690, ['spice' => 1, 'halal' => true, 'featured' => true, 'veg' => false, 'allergens' => ['dairy', 'nuts']]],
                        ['Lamb Nihari', 'Lamb shank braised overnight with bone marrow and warm spices, ginger and lime', 3290, ['spice' => 2, 'halal' => true, 'featured' => true, 'veg' => false]],
                        ['Chana Masala', 'Chickpeas in a tangy onion-tomato masala', 1990, ['spice' => 2, 'veg' => true, 'diet' => ['vegan', 'vegetarian', 'gluten_free']]],
                    ],
                    'Grill' => [
                        ['Suya Skewers', 'Beef skewers rubbed with peanut suya spice, red onion and tomato', 2190, ['spice' => 3, 'halal' => true, 'veg' => false, 'featured' => true, 'allergens' => ['nuts']]],
                        ['Tandoori Lamb Chops', 'Four chops marinated in yoghurt and Kashmiri chilli', 3490, ['spice' => 2, 'halal' => true, 'veg' => false, 'serves' => 2, 'allergens' => ['dairy']]],
                    ],
                    'Breads' => [
                        ['Garlic Naan', 'Fired to order in the tandoor, brushed with garlic butter', 590, ['veg' => true, 'diet' => ['vegetarian'], 'allergens' => ['gluten', 'dairy']]],
                    ],
                    'Sides' => [
                        ['Jollof Rice', 'Smoky tomato and pepper rice, the West African way', 1490, ['spice' => 1, 'veg' => true, 'diet' => ['vegan', 'vegetarian', 'gluten_free'], 'serves' => 2, 'featured' => true]],
                        ['Cucumber Raita', 'Yoghurt, cucumber, roasted cumin', 690, ['veg' => true, 'diet' => ['vegetarian', 'gluten_free'], 'allergens' => ['dairy']]],
                    ],
                    'Drinks' => [
                        ['Mango Lassi', 'Alphonso mango, yoghurt and a pinch of cardamom', 790, ['veg' => true, 'diet' => ['vegetarian', 'gluten_free'], 'allergens' => ['dairy']]],
                        ['Masala Chai', 'Black tea brewed with ginger, cardamom and milk', 550, ['veg' => true, 'diet' => ['vegetarian', 'gluten_free'], 'allergens' => ['dairy']]],
                    ],
                ],
                'reviews' => [['Priya S.', 'Surry Hills', 'The nihari is the best I have had outside Karachi. Rich, slow, perfect.'], ['Tom W.', 'Redfern', 'Ordered pickup on a Friday and it was ready in 15 minutes, still steaming.'], ['Aisha K.', 'Mascot', 'Halal, generous and the suya has real fire. Our new family spot.'], ['Daniel R.', 'Paddington', 'Catered our office party for 60. Everyone asked who did the biryani.']],
            ],
            'sweet-swirl' => [
                'theme' => 'dessert',
                'site' => [
                    'tagline' => 'Small-batch gelato, thick shakes and waffles made to order',
                    'about' => "We churn every gelato in small batches each morning, bake our waffle cones in the window and top everything to order.\n\nCome for a scoop, stay for a shake.",
                    'settings' => ['google_rating' => '4.9', 'google_reviews' => '860', 'pickup_minutes' => '10', 'instagram' => 'sweetswirl.demo', 'flavour_label' => 'Only till Sunday',
                        'catering_title' => 'Birthdays, offices, events', 'catering_text' => 'Gelato carts, cake boxes and shake bars for parties of 10 to 500.',
                        'phone' => '+1 310 555 0142', 'email' => 'hi@sweetswirl.example', 'address' => '1820 Ocean Ave, Santa Monica, CA 90405', 'map_query' => 'Ocean Ave, Santa Monica, CA',
                        'seo_title' => 'Sweet Swirl · Gelato, shakes & waffles in Santa Monica', 'seo_description' => 'Small-batch gelato, thick shakes and made-to-order waffles. Build your own cup, cone or waffle and order pickup online.'],
                ],
                'hours' => [[1, '12:00', '22:00'], [2, '12:00', '22:00'], [3, '12:00', '22:00'], [4, '12:00', '22:30'], [5, '12:00', '23:30'], [6, '11:00', '23:30'], [7, '11:00', '22:00']],
                'groups' => [
                    'Base' => [1, 1, [['Cup', 0], ['Waffle cone', 100], ['Fresh waffle', 300]]],
                    'Scoops' => [1, 3, [['Strawberry', 200], ['Pistachio', 250], ['Chocolate', 200], ['Mango sorbet', 200], ['Vanilla bean', 200]]],
                    'Toppings' => [0, 4, [['Rainbow sprinkles', 50], ['Fresh berries', 120], ['Speculoos crumb', 90], ['Toasted nuts', 90], ['Mini marshmallows', 60]]],
                    'Sauce' => [0, 1, [['Hot fudge', 80], ['Salted caramel', 80], ['Strawberry coulis', 80]]],
                ],
                'menu' => [
                    'Ice Cream' => [
                        ['Build Your Own Scoop', 'Pick a base, up to three scoops, toppings and a sauce', 300, ['groups' => ['Base', 'Scoops', 'Toppings', 'Sauce'], 'featured' => true]],
                        ['Pistachio Gelato', 'Roasted pistachio from small farms, two generous scoops', 650, ['featured' => true, 'veg' => true, 'diet' => ['vegetarian', 'gluten_free'], 'allergens' => ['nuts', 'dairy']]],
                        ['Mango Sorbet', 'Ripe mango and lime, dairy-free', 550, ['veg' => true, 'diet' => ['vegan', 'vegetarian', 'gluten_free']]],
                        ['Strawberry Swirl Gelato', 'Strawberries rippled through sweet cream', 600, ['veg' => true, 'diet' => ['vegetarian', 'gluten_free'], 'allergens' => ['dairy']]],
                    ],
                    'Shakes' => [
                        ['Speculoos Cookie Shake', 'Spiced cookie butter, vanilla gelato and cookie crumb', 850, ['featured' => true, 'veg' => true, 'diet' => ['vegetarian'], 'allergens' => ['dairy', 'gluten']]],
                        ['Double Chocolate Shake', 'Dark chocolate gelato, fudge and cocoa nibs', 800, ['veg' => true, 'diet' => ['vegetarian'], 'allergens' => ['dairy']]],
                        ['Strawberry Cheesecake Shake', 'Strawberry gelato, cheesecake chunks, graham crumb', 850, ['veg' => true, 'diet' => ['vegetarian'], 'allergens' => ['dairy', 'gluten']]],
                    ],
                    'Waffles' => [
                        ['Hazelnut Cocoa Waffle', 'Fresh waffle, hazelnut cocoa spread, banana and whipped cream', 950, ['featured' => true, 'compare' => 1100, 'veg' => true, 'diet' => ['vegetarian'], 'allergens' => ['nuts', 'dairy', 'gluten']]],
                        ['Berry Bliss Waffle', 'Mixed berries, vanilla gelato and strawberry coulis', 990, ['veg' => true, 'diet' => ['vegetarian'], 'allergens' => ['dairy', 'gluten']]],
                    ],
                    'Cakes' => [
                        ['Red Velvet Slice', 'Three layers with cream cheese frosting', 700, ['veg' => true, 'diet' => ['vegetarian'], 'allergens' => ['dairy', 'gluten']]],
                        ['Lemon Pistachio Slice', 'Lemon sponge, pistachio cream', 720, ['veg' => true, 'diet' => ['vegetarian'], 'allergens' => ['nuts', 'dairy', 'gluten']]],
                    ],
                    'Crepes' => [
                        ['Banana Caramel Crepe', 'Thin crepe, banana, salted caramel', 850, ['veg' => true, 'diet' => ['vegetarian'], 'allergens' => ['dairy', 'gluten']]],
                    ],
                    'Drinks' => [
                        ['Iced Matcha Latte', 'Ceremonial matcha over ice with oat milk', 600, ['veg' => true, 'diet' => ['vegan', 'vegetarian']]],
                        ['Sparkling Lemonade', 'Fresh lemon, mint and soda', 450, ['veg' => true, 'diet' => ['vegan', 'vegetarian', 'gluten_free']]],
                    ],
                ],
                'reviews' => [['Maya L.', 'Venice', 'The pistachio tastes like actual pistachios. Building my own cup is dangerous.'], ['Chris P.', 'Santa Monica', 'Best shake on the coast. The speculoos one is unreal.'], ['Hannah J.', 'Culver City', 'Ordered a gelato cart for my daughter’s party. Kids lost their minds.']],
            ],
            'stackd-burgers' => [
                'theme' => 'fastfood',
                'site' => [
                    'tagline' => 'Smashed to order, stacked high, served fast',
                    'about' => 'Two thin patties smashed on a ripping-hot griddle, American cheese, soft potato buns. That is the whole idea, done right every time.',
                    'settings' => ['google_rating' => '4.7', 'google_reviews' => '2310', 'pickup_minutes' => '15', 'promo_strip' => 'Free fries on orders over $30',
                        'phone' => '+1 512 555 0199', 'email' => 'order@stackd.example', 'address' => '901 E 6th St, Austin, TX 78702', 'map_query' => 'E 6th St, Austin, TX',
                        'seo_title' => "Stack'd Burgers · Smash burgers & hot chicken in Austin", 'seo_description' => 'Double smash burgers, Nashville hot chicken and loaded fries. Order pickup in under a minute.'],
                ],
                'hours' => [[1, '11:00', '23:00'], [2, '11:00', '23:00'], [3, '11:00', '23:00'], [4, '11:00', '00:00'], [5, '11:00', '02:00'], [6, '11:00', '02:00'], [7, '11:00', '22:00']],
                'groups' => [
                    'Make it a meal' => [0, 1, [['Fries + drink', 450]]],
                ],
                'menu' => [
                    'Combos' => [
                        ['Solo Combo', 'Double Smash Burger, fries and a drink', 1499, ['compare' => 1797, 'featured' => true]],
                        ['Duo Combo', 'Two burgers, two fries, two drinks', 2799, ['compare' => 3594, 'serves' => 2]],
                        ['Family Box', 'Four burgers, chicken tenders, two large fries, four drinks', 5299, ['compare' => 6990, 'serves' => 4]],
                    ],
                    'Burgers' => [
                        ['Double Smash Burger', 'Two smashed patties, American cheese, pickles, Stack sauce', 999, ['groups' => ['Make it a meal'], 'featured' => true, 'allergens' => ['dairy', 'gluten']]],
                        ['Triple Stack', 'Three patties, three slices of cheese, grilled onions', 1299, ['groups' => ['Make it a meal'], 'allergens' => ['dairy', 'gluten']]],
                        ['Smoky BBQ Burger', 'Bacon, cheddar, crispy onions and BBQ sauce', 1199, ['groups' => ['Make it a meal'], 'spice' => 1, 'allergens' => ['dairy', 'gluten']]],
                        ['Mushroom Swiss Burger', 'Garlic mushrooms, Swiss cheese, truffle mayo', 1149, ['groups' => ['Make it a meal'], 'allergens' => ['dairy', 'gluten', 'egg']]],
                    ],
                    'Chicken' => [
                        ['Nashville Hot Chicken', 'Crispy thigh, cayenne oil, slaw, pickles', 1099, ['groups' => ['Make it a meal'], 'spice' => 3, 'featured' => true, 'allergens' => ['gluten', 'egg']]],
                        ['Chicken Tenders', 'Five buttermilk tenders with two dips', 999, ['allergens' => ['gluten', 'dairy']]],
                    ],
                    'Wraps' => [
                        ['Crispy Chicken Wrap', 'Crispy chicken, lettuce, tomato, ranch', 899, ['groups' => ['Make it a meal'], 'allergens' => ['gluten', 'dairy']]],
                        ['Falafel Wrap', 'Herb falafel, pickled onion, tahini', 849, ['veg' => true, 'diet' => ['vegan', 'vegetarian'], 'allergens' => ['gluten', 'sesame']]],
                    ],
                    'Sides' => [
                        ['Loaded Fries', 'Cheese sauce, bacon bits, jalapeños, Stack sauce', 699, ['spice' => 1, 'featured' => true, 'allergens' => ['dairy']]],
                        ['Classic Fries', 'Skin-on, double cooked, sea salt', 399, ['veg' => true, 'diet' => ['vegan', 'vegetarian', 'gluten_free']]],
                    ],
                    'Drinks' => [
                        ['Thick Shake', 'Vanilla, chocolate or strawberry', 599, ['veg' => true, 'diet' => ['vegetarian'], 'allergens' => ['dairy']]],
                        ['Fresh Lemonade', 'Squeezed in house', 349, ['veg' => true, 'diet' => ['vegan', 'vegetarian', 'gluten_free']]],
                    ],
                    'Desserts' => [
                        ['Cinnamon Churro Bites', 'Cinnamon sugar and chocolate dip', 549, ['veg' => true, 'diet' => ['vegetarian'], 'allergens' => ['gluten', 'dairy']]],
                    ],
                ],
                'reviews' => [['Marcus T.', 'Austin', 'Fastest pickup in town. Burger was hot, crispy edges, perfect.'], ['Jess V.', 'East Austin', 'The Nashville hot is not playing around. Get the meal.'], ['Leo M.', 'Downtown', 'Ordered from my phone at the light, food was ready when I parked.']],
            ],
        ];
    }

    /** @param array<string, mixed> $spec */
    public static function run(array $spec): void
    {
        $branch = Branch::query()->where('is_default', true)->first() ?? Branch::query()->firstOrFail();
        TenantSite::query()->firstOrCreate([])->update([
            'is_published' => true, 'theme_key' => $spec['theme'], 'tagline' => ['en' => $spec['site']['tagline']], 'about' => ['en' => $spec['site']['about']],
            'settings' => $spec['site']['settings'], 'social_links' => ['instagram' => 'https://instagram.com/'],
        ]);

        if (MenuItem::query()->exists()) {
            self::extras($spec);

            return;
        }

        $diet = DietaryTag::query()->pluck('id', 'key');
        $allergens = Allergen::query()->pluck('id', 'key');
        $groups = [];
        foreach ($spec['groups'] as $name => [$min, $max, $options]) {
            $group = AddonGroup::query()->create(['name' => ['en' => $name], 'internal_name' => $name, 'min_select' => $min, 'max_select' => $max, 'is_active' => true]);
            foreach ($options as $i => [$option, $price]) {
                Addon::query()->create(['addon_group_id' => $group->id, 'name' => ['en' => $option], 'price_minor' => $price, 'max_quantity' => 1, 'is_active' => true, 'sort' => $i]);
            }
            $groups[$name] = $group->id;
        }

        $categories = [];
        $sort = 0;
        foreach ($spec['menu'] as $category => $items) {
            $c = MenuCategory::query()->create(['name' => ['en' => $category], 'is_active' => true, 'sort' => $sort++]);
            $categories[] = $c->id;
            foreach ($items as $i => [$name, $about, $price, $x]) {
                $item = MenuItem::query()->create([
                    'menu_category_id' => $c->id, 'name' => ['en' => $name], 'description' => ['en' => $about], 'price_minor' => $price,
                    'compare_at_minor' => $x['compare'] ?? null, 'is_active' => true, 'is_featured' => $x['featured'] ?? false, 'sort' => $i,
                    'spice_level' => $x['spice'] ?? 0, 'is_veg' => $x['veg'] ?? null, 'is_halal' => $x['halal'] ?? false, 'serves' => $x['serves'] ?? null, 'prep_minutes' => 10,
                ]);
                $item->dietaryTags()->sync(array_values(array_filter(array_map(fn ($k) => $diet[$k] ?? null, $x['diet'] ?? []))));
                $item->allergens()->sync(array_values(array_filter(array_map(fn ($k) => $allergens[$k] ?? null, $x['allergens'] ?? []))));
                $item->addonGroups()->sync(array_values(array_filter(array_map(fn ($g) => $groups[$g] ?? null, $x['groups'] ?? []))));
            }
        }

        $menu = Menu::query()->create(['name' => ['en' => 'All day'], 'is_online' => true, 'is_pos' => true, 'is_active' => true, 'sort' => 0]);
        $menu->categories()->sync($categories);
        OnlineMenu::query()->firstOrCreate(['slug' => 'order'], ['menu_id' => $menu->id, 'name' => 'Order online', 'is_active' => true, 'is_default' => true]);

        foreach ($spec['hours'] as [$day, $opens, $closes]) {
            OpeningHour::query()->create(['branch_id' => $branch->id, 'service' => 'all', 'weekday' => $day, 'opens_at' => $opens, 'closes_at' => $closes]);
        }
        foreach ($spec['reviews'] as $i => [$who, $from, $quote]) {
            SiteBlock::query()->create(['type' => 'testimonial', 'title' => ['en' => $who], 'subtitle' => ['en' => $from], 'body' => ['en' => $quote], 'meta' => ['rating' => 5], 'sort' => $i]);
        }
        SiteBlock::query()->create(['type' => 'team', 'title' => ['en' => 'Head chef'], 'subtitle' => ['en' => 'Kitchen'], 'sort' => 0]);
        foreach (range(1, 6) as $i) {
            GalleryImage::query()->create(['caption' => ['en' => Str::headline($spec['theme']).' moment '.$i], 'is_visible' => true, 'sort' => $i]);
        }
        self::extras($spec);
    }

    /**
     * Content the orange heritage homepage needs: discounts, set meals, one active offer, blog posts and
     * homepage texts. Safe to run again.
     *
     * @param  array<string, mixed>  $spec
     */
    private static function extras(array $spec): void
    {
        if ($spec['theme'] !== 'heritage') {
            return;
        }

        foreach (['Butter Chicken' => 2990, 'Suya Skewers' => 2490, 'Vegetable Biryani' => 2690, 'Mango Lassi' => 950] as $name => $old) {
            MenuItem::query()->where('name->en', $name)->update(['compare_at_minor' => $old]);
        }
        // Rice dishes live together; realistic prep times per dish.
        if (($rice = MenuCategory::query()->where('name->en', 'Biryani')->first()) !== null) {
            $rice->update(['name' => ['en' => 'Biryani & Rice']]);
        }
        $rice ??= MenuCategory::query()->where('name->en', 'Biryani & Rice')->first();
        if ($rice !== null) {
            MenuItem::query()->where('name->en', 'Jollof Rice')->update(['menu_category_id' => $rice->id]);
        }
        foreach (['Garlic Naan' => 8, 'Cucumber Raita' => 5, 'Mango Lassi' => 4, 'Masala Chai' => 6, 'Chana Masala' => 12, 'Butter Chicken' => 15, 'Lamb Nihari' => 15,
            'Chicken Dum Biryani' => 20, 'Vegetable Biryani' => 18, 'Jollof Rice' => 15, 'Suya Skewers' => 18, 'Tandoori Lamb Chops' => 25] as $name => $minutes) {
            MenuItem::query()->where('name->en', $name)->update(['prep_minutes' => $minutes]);
        }

        // Two dishes with a required choice, so their cards show "Customise" and use the item modal.
        foreach ([
            'Chicken Dum Biryani' => ['Size', [['Regular', 0], ['Family (serves 3–4)', 1800]]],
            'Butter Chicken' => ['Spice', [['Mild', 0], ['Medium', 0], ['Hot', 0]]],
        ] as $dish => [$groupName, $options]) {
            $item = MenuItem::query()->where('name->en', $dish)->first();
            if ($item === null || AddonGroup::query()->where('internal_name', $groupName.': '.$dish)->exists()) {
                continue;
            }
            $group = AddonGroup::query()->create(['name' => ['en' => $groupName], 'internal_name' => $groupName.': '.$dish, 'min_select' => 1, 'max_select' => 1, 'is_active' => true]);
            foreach ($options as $j => [$label, $price]) {
                Addon::query()->create(['addon_group_id' => $group->id, 'name' => ['en' => $label], 'price_minor' => $price, 'max_quantity' => 1, 'is_active' => true, 'sort' => $j]);
            }
            $item->addonGroups()->syncWithoutDetaching([$group->id]);
        }

        // Set meals: their own category, each with an "Includes" list (shown on the card, never a choice).
        MenuItem::query()->whereIn('name->en', ['Chicken Dum Biryani', 'Lamb Nihari', 'Tandoori Lamb Chops'])->update(['is_set_meal' => false]);
        if (MenuItem::query()->where('name->en', 'Biryani Feast')->doesntExist() && ($menu = Menu::query()->first()) !== null) {
            $cat = MenuCategory::query()->create(['name' => ['en' => 'Set Meals'], 'is_active' => true, 'sort' => 99]);
            $menu->categories()->syncWithoutDetaching([$cat->id]);
            foreach ([
                ['Biryani Feast', 'Chicken dum biryani with cucumber raita and a mango lassi', 3690, ['Chicken Dum Biryani', 'Cucumber Raita', 'Mango Lassi']],
                ['Nihari Night', 'Overnight lamb nihari with garlic naan and masala chai', 3790, ['Lamb Nihari', 'Garlic Naan', 'Masala Chai']],
                ['Grill Platter for Two', 'Tandoori lamb chops and suya skewers with jollof rice and naan', 6990, ['Tandoori Lamb Chops', 'Suya Skewers', 'Jollof Rice', 'Garlic Naan']],
            ] as $i => [$name, $about, $price, $parts]) {
                $item = MenuItem::query()->create(['menu_category_id' => $cat->id, 'name' => ['en' => $name], 'description' => ['en' => $about], 'price_minor' => $price,
                    'is_active' => true, 'is_set_meal' => true, 'is_halal' => true, 'serves' => count($parts) > 3 ? 2 : 1, 'prep_minutes' => 20, 'sort' => $i]);
                $group = AddonGroup::query()->create(['name' => ['en' => 'Includes'], 'internal_name' => 'Includes: '.$name, 'min_select' => 0, 'max_select' => 1, 'is_active' => true]);
                foreach ($parts as $j => $part) {
                    Addon::query()->create(['addon_group_id' => $group->id, 'name' => ['en' => $part], 'price_minor' => 0, 'max_quantity' => 1, 'is_active' => true, 'sort' => $j]);
                }
                $item->addonGroups()->sync([$group->id]);
            }
        }

        $site = TenantSite::query()->firstOrCreate([]);
        $site->update(['settings' => [...(array) $site->settings,
            'hero_headline' => 'Tradition Meets Taste — Desi Dining Elevated',
            'hero_subtext' => 'Slow-cooked curries, smoky grills and naan from the tandoor, made the way our family always has.',
            'about_title' => 'Discover the Real Taste of the Desi Kitchen',
            'about_text' => 'We toast and grind every spice blend in-house, buy halal meat from butchers we have known for years and cook our nihari overnight. Come for dinner, order for pickup, or let us cater your next celebration.',
            'about_card_1' => 'Online Ordering & Delivery', 'about_card_2' => 'Fresh, Halal Ingredients', 'about_card_3' => 'Table Reservations',
            'promo_bar_text' => 'Get 10% off your first online order with code WELCOME10',
            'sale_title' => 'Anniversary sale',
            'footer_about' => 'Family recipes from Lahore, Hyderabad and Lagos, cooked fresh in Surry Hills since 1998.',
        ]]);

        if (SiteBlock::query()->where('type', 'promo')->doesntExist()) {
            SiteBlock::query()->create(['type' => 'promo', 'title' => ['en' => 'Explore Our Menu and Get 20% Discount'], 'subtitle' => ['en' => 'Tuesday to Thursday, on pickup and dine-in orders.'],
                'meta' => ['badge' => 'We provide regular deals and offers', 'coupon' => 'SAFFRON20', 'collection' => 'Anniversary sale'], 'link_label' => ['en' => 'Get Discount Now'], 'ends_at' => now()->addDays(30)]);
        }

        if (SitePost::query()->doesntExist()) {
            $cat = SitePostCategory::query()->firstOrCreate(['slug' => 'kitchen'], ['name' => ['en' => 'From the kitchen']]);
            foreach ([
                ['How we make our dum biryani', 'how-we-make-dum-biryani', 'Layered, sealed and slow-cooked: the four hours behind every plate.'],
                ['Five spices we grind every week', 'five-spices-we-grind', 'Cumin, coriander, black cardamom, clove and Kashmiri chilli, and why fresh matters.'],
                ['Planning a party menu for 50', 'party-menu-for-50', 'Our chef’s guide to feeding a crowd without the stress.'],
            ] as $i => [$title, $slug, $excerpt]) {
                SitePost::query()->create(['site_post_category_id' => $cat->id, 'title' => ['en' => $title], 'slug' => $slug, 'excerpt' => ['en' => $excerpt],
                    'body' => ['en' => '<p>'.$excerpt.'</p><p>Ask our team for the full story next time you visit.</p>'], 'published_at' => now()->subDays(4 + $i * 7)]);
            }
        }
    }
}
