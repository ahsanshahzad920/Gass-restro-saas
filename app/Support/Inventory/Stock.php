<?php

declare(strict_types=1);

namespace App\Support\Inventory;

use App\Enums\OrderStatus;
use App\Models\Branch;
use App\Models\Ingredient;
use App\Models\Membership;
use App\Models\Order;
use App\Models\RecipeLine;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\Notifications\NotificationHub;
use App\Support\Settings\TenantSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Every stock change goes through here: the level row is locked, the ledger gets a line, and
 * a low-stock alert goes to the bell once, the first time an ingredient drops to its reorder level.
 */
final class Stock
{
    /** @param array<string, mixed> $attributes order_id, purchase_id, stock_transfer_id, reason_id, note, user_id, unit_cost_minor */
    public function move(Ingredient $ingredient, Branch $branch, float $quantity, string $type, array $attributes = [], bool $mayGoNegative = true): StockMovement
    {
        return DB::transaction(function () use ($ingredient, $branch, $quantity, $type, $attributes, $mayGoNegative): StockMovement {
            StockLevel::query()->createOrFirst(['ingredient_id' => $ingredient->id, 'branch_id' => $branch->id], ['quantity' => 0]);
            $level = StockLevel::query()->where('ingredient_id', $ingredient->id)->where('branch_id', $branch->id)->lockForUpdate()->firstOrFail();
            $balance = round((float) $level->quantity + $quantity, 3);

            if ($balance < 0 && ! $mayGoNegative && ! (bool) app(TenantSettings::class)->get('inventory.allow_negative')) {
                throw ValidationException::withMessages(['quantity' => __('Only :qty of :name in stock at :branch.', ['qty' => $level->quantity, 'name' => $ingredient->name, 'branch' => $branch->name])]);
            }

            $low = $balance <= (float) $ingredient->reorder_level && (float) $ingredient->reorder_level > 0;
            $alert = $low && $level->alerted_at === null;
            $level->forceFill(['quantity' => $balance, 'alerted_at' => $low ? ($level->alerted_at ?? now()) : null])->save();

            $movement = StockMovement::query()->create([
                'ingredient_id' => $ingredient->id, 'branch_id' => $branch->id, 'type' => $type, 'quantity' => $quantity, 'balance_after' => $balance,
                ...array_intersect_key($attributes, array_flip(['order_id', 'purchase_id', 'stock_transfer_id', 'reason_id', 'note', 'user_id', 'unit_cost_minor'])),
            ]);

            if ($alert) {
                DB::afterCommit(fn () => $this->alert($ingredient, $branch, $balance));
            }

            return $movement;
        });
    }

    /** Takes the recipe of every item (and its options) out of stock, once per order. */
    public function deductOrder(Order $order): void
    {
        if ($order->status !== OrderStatus::Completed || StockMovement::query()->where('order_id', $order->id)->where('type', 'sale')->exists()) {
            return;
        }

        $order->loadMissing('items.addons');
        $needs = [];

        foreach ($order->items as $item) {
            // [recipe line, portions per item]: the product once, each option as many times as chosen.
            $lines = RecipeLine::query()->where('menu_item_id', $item->menu_item_id)->get()->map(fn (RecipeLine $l) => [$l, 1])->all();
            foreach ($item->addons as $addon) {
                foreach (RecipeLine::query()->where('addon_id', $addon->addon_id)->get() as $l) {
                    $lines[] = [$l, (int) $addon->quantity];
                }
            }
            foreach ($lines as [$line, $times]) {
                $qty = (float) $line->quantity * (1 + (float) $line->loss_percent / 100) * $item->quantity * $times;
                $needs[$line->ingredient_id] = ($needs[$line->ingredient_id] ?? 0) + $qty;
            }
        }

        $branch = Branch::query()->findOrFail($order->branch_id);
        DB::transaction(function () use ($needs, $branch, $order): void {
            foreach ($needs as $ingredientId => $qty) {
                $ingredient = Ingredient::withTrashed()->find($ingredientId);
                if ($ingredient !== null && $qty > 0) {
                    $this->move($ingredient, $branch, -round($qty, 3), 'sale', ['order_id' => $order->id, 'unit_cost_minor' => $ingredient->cost_minor]);
                }
            }
        });
    }

    /** Puts an order's ingredients back after a full refund, when the setting asks for it. Once only. */
    public function reverseOrder(Order $order): void
    {
        if (StockMovement::query()->where('order_id', $order->id)->where('type', 'sale_reversal')->exists()) {
            return;
        }

        DB::transaction(function () use ($order): void {
            foreach (StockMovement::query()->where('order_id', $order->id)->where('type', 'sale')->with(['ingredient', 'branch'])->get() as $sale) {
                if ($sale->ingredient !== null && $sale->branch !== null) {
                    $this->move($sale->ingredient, $sale->branch, -(float) $sale->quantity, 'sale_reversal', ['order_id' => $order->id]);
                }
            }
        });
    }

    private function alert(Ingredient $ingredient, Branch $branch, float $balance): void
    {
        $users = User::query()->whereIn('id', Membership::query()->where('status', 'active')->select('user_id'))->get()
            ->filter(fn (User $u) => $u->can('ingredients.viewAny'));

        app(NotificationHub::class)->send($users, 'stock.low', __('Low stock: :name', ['name' => $ingredient->name]),
            __(':qty left at :branch. Reorder level is :level.', ['qty' => $balance, 'branch' => $branch->name, 'level' => (float) $ingredient->reorder_level]));
    }
}
