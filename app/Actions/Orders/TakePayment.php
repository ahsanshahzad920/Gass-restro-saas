<?php

declare(strict_types=1);

namespace App\Actions\Orders;

use App\Enums\PaymentGateway;
use App\Enums\PaymentStatus;
use App\Events\Orders\OrderRefunded;
use App\Events\Orders\PaymentCaptured;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\OrderRefund;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Payments and refunds. An order can be paid in several parts (split bill) with different methods.
 * Methods: cash, card (the restaurant's own terminal), gift_card, voucher, online. A gateway reference
 * makes a payment idempotent: the same reference never pays twice.
 */
final class TakePayment
{
    public const array METHODS = ['cash', 'card', 'gift_card', 'online'];

    /**
     * @param  array<int, int>|null  $items  Split by item: order item id => quantity this payment covers.
     */
    public function pay(Order $order, string $method, int $amount, ?int $tendered = null, ?string $reference = null, ?User $by = null, ?array $items = null, ?PaymentGateway $gateway = null, ?string $idempotencyKey = null): OrderPayment
    {
        if (! in_array($method, self::METHODS, true) || $amount <= 0) {
            throw ValidationException::withMessages(['amount' => __('Enter an amount and a payment method.')]);
        }

        return DB::transaction(function () use ($order, $method, $amount, $reference, $by, $items, $gateway, $idempotencyKey): OrderPayment {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);

            // A double tap or a retry with the same client key returns the first payment, never a second charge.
            // The order row lock serialises same-order attempts; the (tenant_id, idempotency_key) unique index is the backstop.
            if ($idempotencyKey !== null && ($done = OrderPayment::query()->where('order_id', $order->id)->where('idempotency_key', $idempotencyKey)->first()) !== null) {
                return $done;
            }

            if ($reference !== null && ($existing = OrderPayment::query()->where('order_id', $order->id)->where('gateway_reference', $reference)->first()) !== null) {
                return $existing;
            }

            $due = $order->total_minor - $this->paid($order);

            if ($due <= 0) {
                throw ValidationException::withMessages(['amount' => __('This order is already paid.')]);
            }

            if ($method !== 'cash' && $amount > $due) {
                throw ValidationException::withMessages(['amount' => __('Only cash can be more than the amount due.')]);
            }

            if ($items !== null && $items !== []) {
                $itemsAmount = $this->itemsAmount($order, $items);
                if ($method !== 'cash' && $amount !== min($itemsAmount, $due)) {
                    throw ValidationException::withMessages(['amount' => __('The amount must match the items chosen.')]);
                }
                $amount = $method === 'cash' ? max($amount, $itemsAmount) : $amount;
                $applied = min($itemsAmount, $due);
            } else {
                $applied = min($amount, $due);
            }
            $payment = new OrderPayment;
            $payment->forceFill([
                'order_id' => $order->id,
                'gateway' => $method === 'online' ? ($gateway ?? PaymentGateway::Stripe) : PaymentGateway::Offline,
                'gateway_reference' => $reference,
                'idempotency_key' => $idempotencyKey,
                'method' => $method,
                'status' => PaymentStatus::Paid,
                'currency_code' => $order->currency_code,
                'amount_minor' => $applied,
                'tendered_minor' => $method === 'cash' ? max($amount, $applied) : null,
                'meta' => array_filter(['by' => $by?->id, 'items' => $items ?: null]),
                'paid_at' => now(),
            ])->save();

            $this->refreshStatus($order);
            DB::afterCommit(fn () => PaymentCaptured::dispatch($order));

            return $payment;
        });
    }

    public function refund(OrderPayment $payment, int $amount, string $reason, ?int $reasonId = null, ?User $by = null, ?string $gatewayReference = null): OrderRefund
    {
        return DB::transaction(function () use ($payment, $amount, $reason, $reasonId, $by, $gatewayReference): OrderRefund {
            $payment = OrderPayment::query()->lockForUpdate()->findOrFail($payment->id);
            $refunded = (int) OrderRefund::query()->where('order_payment_id', $payment->id)->sum('amount_minor');

            if ($amount <= 0 || $amount > $payment->amount_minor - $refunded) {
                throw ValidationException::withMessages(['amount' => __('You can refund up to :amount on this payment.', ['amount' => $payment->amount_minor - $refunded])]);
            }

            $refund = new OrderRefund;
            $refund->forceFill([
                'order_payment_id' => $payment->id, 'user_id' => $by?->id, 'status' => 'succeeded', 'gateway_reference' => $gatewayReference,
                'amount_minor' => $amount, 'reason' => mb_substr($reason, 0, 255), 'reason_id' => $reasonId,
            ])->save();

            $order = Order::query()->lockForUpdate()->findOrFail($payment->order_id);
            $order->forceFill(['refunded_minor' => $order->refunded_minor + $amount])->save();
            $this->refreshStatus($order);
            // Keep the customer's spend net of refunds and claw back the proportional loyalty points.
            app(\App\Support\Growth\Loyalty::class)->reverseForRefund($order, $amount);

            activity('orders')->causedBy($by)->performedOn($order)->event('order.refunded')->withProperties(['amount' => $amount, 'reason' => $reason])->log('Refund');
            DB::afterCommit(fn () => OrderRefunded::dispatch($order));

            return $refund;
        });
    }

    /**
     * Lines already covered by split-by-item payments: order item id => quantity.
     * Refunds never change this or paid(): a refund returns money but the payment row stays Paid,
     * so its lines stay paid and the amount due does not go up (the order shows Partially refunded).
     *
     * @return array<int, int>
     */
    public function paidItems(Order $order): array
    {
        $paid = [];
        foreach (OrderPayment::query()->where('order_id', $order->id)->where('status', PaymentStatus::Paid)->get() as $payment) {
            foreach ((array) ($payment->meta['items'] ?? []) as $id => $qty) {
                $paid[(int) $id] = ($paid[(int) $id] ?? 0) + (int) $qty;
            }
        }

        return $paid;
    }

    /**
     * What the chosen lines cost (their share of the line total, which already has discounts and tax).
     * Refuses lines of another order and lines already paid.
     *
     * @param  array<int, int>  $items
     */
    public function itemsAmount(Order $order, array $items): int
    {
        $lines = $order->items()->get()->keyBy('id');
        $paid = $this->paidItems($order);
        $amount = 0;

        foreach ($items as $id => $qty) {
            $line = $lines->get((int) $id);
            $qty = (int) $qty;
            if ($line === null || $qty < 1 || $qty > $line->quantity - ($paid[(int) $id] ?? 0)) {
                throw ValidationException::withMessages(['amount' => __('Some of these items are already paid.')]);
            }
            $amount += intdiv($line->total_minor * $qty, $line->quantity);
        }

        return $amount;
    }

    public function paid(Order $order): int
    {
        return (int) OrderPayment::query()->where('order_id', $order->id)->where('status', PaymentStatus::Paid)->sum('amount_minor');
    }

    private function refreshStatus(Order $order): void
    {
        $paid = $this->paid($order);
        $status = match (true) {
            $order->refunded_minor > 0 && $order->refunded_minor >= $paid => PaymentStatus::Refunded,
            $order->refunded_minor > 0 => PaymentStatus::PartiallyRefunded,
            $paid >= $order->total_minor => PaymentStatus::Paid,
            default => PaymentStatus::Pending,
        };

        $order->forceFill(['payment_status' => $status])->save();
    }
}
