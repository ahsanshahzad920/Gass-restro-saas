<?php

declare(strict_types=1);

use App\Filament\Restaurant\Resources\IngredientResource\ManageIngredients;
use App\Filament\Restaurant\Resources\PurchaseResource\ManagePurchases;
use App\Filament\Restaurant\Resources\StockMovementResource\ManageStockMovements;
use App\Filament\Restaurant\Resources\SupplierResource\ManageSuppliers;
use App\Filament\Restaurant\Resources\UnitResource\ManageUnits;
use App\Models\Branch;
use App\Models\Ingredient;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\Unit;
use App\Support\Inventory\Stock;

it('Inventory: owner opens every screen, other restaurants stay hidden', function (): void {
    $other = withAllModules(restaurant('second-place'));
    $foreign = $other->run(function (): array {
        $unit = Unit::query()->create(['name' => 'Their gram', 'symbol' => 'g', 'factor' => 1]);
        $ingredient = Ingredient::query()->create(['name' => 'Their rice', 'unit_id' => $unit->id]);
        $move = app(Stock::class)->move($ingredient, Branch::query()->firstOrFail(), 10, 'adjustment');
        $supplier = Supplier::query()->create(['name' => 'Their supplier']);
        $purchase = Purchase::query()->create(['supplier_id' => $supplier->id, 'branch_id' => Branch::query()->value('id')]);

        return [ManageUnits::class => [$unit], ManageIngredients::class => [$ingredient], ManageStockMovements::class => [$move], ManageSuppliers::class => [$supplier], ManagePurchases::class => [$purchase]];
    });

    moduleSmoke(withAllModules(restaurant()), $other, ['units', 'ingredients', 'recipes', 'stock-movements', 'suppliers', 'purchases', 'stock-transfers'], $foreign);
});
