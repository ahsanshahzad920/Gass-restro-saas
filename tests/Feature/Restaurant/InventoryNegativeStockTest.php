<?php

declare(strict_types=1);

use App\Enums\OrderStatus;
use App\Filament\Restaurant\Resources\ProductResource;
use App\Models\Branch;
use App\Models\Ingredient;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\RecipeLine;
use App\Models\StockLevel;
use App\Models\Unit;
use App\Support\Inventory\Stock;
use App\Support\Settings\TenantSettings;
use Illuminate\Validation\ValidationException;

/*
 * Negative-stock rule: a sale always deducts (you cannot un-sell a completed order), so stock may go
 * below zero; manual changes respect the inventory.allow_negative setting. Oversold stock must then be
 * visible — on the dashboards (counted elsewhere) and flagged on the product that depends on it.
 */

function stockFixture(): array
{
    $tenant = withAllModules(restaurant());
    inPanel($tenant);
    $branch = Branch::query()->firstOrFail();
    $unit = Unit::query()->create(['name' => 'Gram', 'symbol' => 'g', 'factor' => 1]);
    $ingredient = Ingredient::query()->create(['name' => 'Rice', 'unit_id' => $unit->id, 'reorder_level' => 2, 'cost_minor' => 100]);
    app(Stock::class)->move($ingredient, $branch, 5, 'adjustment'); // 5g on hand

    return [$branch, $ingredient, $unit];
}

it('blocks a manual change below zero when the setting forbids it, but a sale always deducts', function (): void {
    [$branch, $ingredient] = stockFixture();
    app(TenantSettings::class)->set('inventory.allow_negative', false);

    // Manual adjustment of -10 from 5 would hit -5: blocked.
    expect(fn () => app(Stock::class)->move($ingredient, $branch, -10, 'adjustment', [], mayGoNegative: false))
        ->toThrow(ValidationException::class);
    expect((float) StockLevel::query()->where('ingredient_id', $ingredient->id)->value('quantity'))->toBe(5.0);

    // A sale deducts regardless, taking the level negative.
    app(Stock::class)->move($ingredient, $branch, -8, 'sale');
    expect((float) StockLevel::query()->where('ingredient_id', $ingredient->id)->value('quantity'))->toBe(-3.0);
});

it('flags a product whose recipe ingredient has run out', function (): void {
    [$branch, $ingredient] = stockFixture();
    $category = MenuCategory::query()->create(['name' => ['en' => 'Mains'], 'is_active' => true]);
    $dish = MenuItem::query()->create(['menu_category_id' => $category->id, 'name' => ['en' => 'Jollof'], 'price_minor' => 2000, 'is_active' => true]);
    RecipeLine::query()->create(['menu_item_id' => $dish->id, 'ingredient_id' => $ingredient->id, 'quantity' => 1]);

    $dish->load('recipeLines.ingredient.levels');
    expect(ProductResource::recipeStockState($dish))->toBeNull(); // 5g on hand, above the reorder level of 2

    // Oversell it below zero: now "out".
    app(Stock::class)->move($ingredient, $branch, -6, 'sale');
    expect(ProductResource::recipeStockState($dish->fresh()->load('recipeLines.ingredient.levels')))->toBe('out');
})->group('browser');
