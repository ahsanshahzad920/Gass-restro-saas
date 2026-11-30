<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Filament\Restaurant\Resources\PurchaseResource;
use App\Models\Branch;
use App\Models\Ingredient;
use App\Models\MenuItem;
use App\Models\Purchase;
use App\Models\RecipeLine;
use App\Models\Supplier;
use App\Models\Unit;

/** Units, ingredients with recipes for the main dishes, two suppliers and a received delivery at each branch. */
final class InventoryDemo
{
    public static function run(): void
    {
        if (Unit::query()->exists()) {
            return;
        }

        $g = Unit::query()->create(['name' => 'Gram', 'symbol' => 'g', 'factor' => 1]);
        Unit::query()->create(['name' => 'Kilogram', 'symbol' => 'kg', 'base_unit_id' => $g->id, 'factor' => 1000]);
        $ml = Unit::query()->create(['name' => 'Millilitre', 'symbol' => 'ml', 'factor' => 1]);
        Unit::query()->create(['name' => 'Litre', 'symbol' => 'l', 'base_unit_id' => $ml->id, 'factor' => 1000]);
        $each = Unit::query()->create(['name' => 'Each', 'symbol' => 'ea', 'factor' => 1]);

        $make = fn (string $name, Unit $unit, int $cost, float $reorder) => Ingredient::query()->create(['name' => $name, 'unit_id' => $unit->id, 'cost_minor' => $cost, 'reorder_level' => $reorder, 'is_active' => true]);
        $rice = $make('Long-grain rice', $g, 1, 5000);
        $chicken = $make('Chicken thigh', $g, 2, 4000);
        $tomato = $make('Tomato base', $ml, 1, 3000);
        $beef = $make('Beef rump', $g, 3, 3000);
        $goat = $make('Goat shoulder', $g, 3, 3000);
        $plantain = $make('Plantain', $each, 90, 20);
        $injera = $make('Injera', $each, 120, 30);
        $hibiscus = $make('Hibiscus concentrate', $ml, 1, 2000);
        $chilli = $make('Scotch bonnet', $each, 25, 40);

        $recipes = [
            'Jollof rice with chicken' => [[$rice, 180], [$chicken, 220], [$tomato, 120], [$plantain, 0.5]],
            'Suya beef skewers' => [[$beef, 160], [$chilli, 0.5]],
            'Doro wat' => [[$chicken, 250], [$injera, 2], [$chilli, 1]],
            'Nyama choma platter' => [[$goat, 300]],
            'Hibiscus cooler' => [[$hibiscus, 120]],
        ];
        foreach ($recipes as $dish => $lines) {
            $item = MenuItem::query()->get()->first(fn (MenuItem $m) => $m->getTranslation('name', 'en') === $dish);
            foreach ($lines as [$ingredient, $qty]) {
                RecipeLine::query()->create(['menu_item_id' => $item?->id, 'ingredient_id' => $ingredient->id, 'quantity' => $qty, 'loss_percent' => $ingredient->unit_id === $each->id ? 0 : 5]);
            }
        }

        $market = Supplier::query()->create(['name' => 'Footscray Fresh Market', 'contact_name' => 'Linh', 'phone' => '03 9000 1100', 'is_active' => true]);
        Supplier::query()->create(['name' => 'Pan-African Pantry Imports', 'contact_name' => 'Kofi', 'email' => 'orders@pantry.example', 'is_active' => true]);

        foreach (Branch::query()->get() as $i => $branch) {
            $purchase = Purchase::query()->create(['supplier_id' => $market->id, 'branch_id' => $branch->id, 'status' => 'ordered', 'reference' => 'INV-'.(4100 + $i)]);
            foreach ([[$rice, 25000, 1], [$chicken, 12000, 2], [$tomato, 10000, 1], [$beef, 6000, 3], [$goat, 2500, 3], [$plantain, 60, 90], [$injera, 80, 120], [$hibiscus, 8000, 1], [$chilli, 150, 25]] as [$ingredient, $qty, $cost]) {
                $purchase->lines()->create(['ingredient_id' => $ingredient->id, 'quantity' => $qty, 'unit_cost_minor' => $cost]);
            }
            PurchaseResource::receive($purchase);
        }
    }
}
