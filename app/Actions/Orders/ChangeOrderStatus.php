<?php

declare(strict_types=1);

namespace App\Actions\Orders;

use App\Enums\DiningTableStatus;
use App\Enums\OrderStatus;
use App\Events\Orders\OrderCancelled;
use App\Events\Orders\OrderCompleted;
use App\Events\Orders\OrderStatusChanged;
use App\Models\DiningTable;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Moves an order along its status steps, with history. Completing it lets stock and loyalty react. */
final class ChangeOrderStatus
{
    public function handle(Order $order, OrderStatus $next, ?User $by = null, ?string $note = null): Order
    {
        return DB::transaction(function () use ($order, $next, $by, $note): Order {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);
            $from = $order->status;

            if ($from === $next) {
                return $order;
            }

            $paid = app(TakePayment::class)->paid($order);
            if ($next === OrderStatus::Completed && $paid > 0 && $paid < $order->total_minor - $order->refunded_minor) {
                throw ValidationException::withMessages(['status' => __('This order has a balance due. Take the payment before closing it.')]);
            }

            if (! $from->canBecome($next, $order->type)) {
                throw ValidationException::withMessages(['status' => __('An order that is :from cannot become :to.', ['from' => __($from->value), 'to' => __($next->value)])]);
            }

            $changes = ['status' => $next];
            $changes += match ($next) {
                OrderStatus::Accepted => ['accepted_at' => now()],
                OrderStatus::Completed => ['completed_at' => now()],
                OrderStatus::Cancelled => ['cancelled_at' => now(), 'cancel_reason' => $note],
                default => [],
            };

            $order->forceFill($changes)->save();
            (new OrderStatusHistory)->forceFill(['order_id' => $order->id, 'user_id' => $by?->id, 'from_status' => $from, 'to_status' => $next, 'note' => $note])->save();

            if ($next === OrderStatus::Ready) {
                $order->items()->update(['kitchen_status' => 'ready', 'prepared_at' => now()]);
            }

            if ($next->isFinal() && $order->dining_table_id !== null
                && ! Order::query()->where('dining_table_id', $order->dining_table_id)->whereKeyNot($order->id)->whereNotIn('status', [OrderStatus::Completed, OrderStatus::Cancelled])->exists()) {
                DiningTable::query()->whereKey($order->dining_table_id)->where('status', DiningTableStatus::Occupied)->update(['status' => DiningTableStatus::Available]);
            }

            DB::afterCommit(function () use ($order, $next): void {
                OrderStatusChanged::dispatch($order);
                match ($next) {
                    OrderStatus::Completed => OrderCompleted::dispatch($order),
                    OrderStatus::Cancelled => OrderCancelled::dispatch($order),
                    default => null,
                };
            });

            return $order;
        });
    }
}
