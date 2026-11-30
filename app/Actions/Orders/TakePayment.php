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

    public function pay(Order $order, string $method, int $amount, ?int $tendered = null, ?string $reference = null, ?User $by = null): OrderPayment
    {
        if (! in_array($method, self::METHODS, true) || $amount <= 0) {
            throw ValidationException::withMessages(['amount' => __('Enter an amount and a payment method.')]);
        }

        return DB::transaction(function () use ($order, $method, $amount, $reference, $by): OrderPayment {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);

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

            $applied = min($amount, $due);
            $payment = new OrderPayment;
            $payment->forceFill([
                'order_id' => $order->id,
                'gateway' => $method === 'online' ? PaymentGateway::Stripe : PaymentGateway::Offline,
                'gateway_reference' => $reference,
                'method' => $method,
                'status' => PaymentStatus::Paid,
                'currency_code' => $order->currency_code,
                'amount_minor' => $applied,
                'tendered_minor' => $method === 'cash' ? max($amount, $applied) : null,
                'meta' => ['by' => $by?->id],
                'paid_at' => now(),
            ])->save();

            $this->refreshStatus($order);
            DB::afterCommit(fn () => PaymentCaptured::dispatch($order));

            return $payment;
        });
    }

    public function refund(OrderPayment $payment, int $amount, string $reason, ?int $reasonId = null, ?User $by = null): OrderRefund
    {
        return DB::transaction(function () use ($payment, $amount, $reason, $reasonId, $by): OrderRefund {
            $payment = OrderPayment::query()->lockForUpdate()->findOrFail($payment->id);
            $refunded = (int) OrderRefund::query()->where('order_payment_id', $payment->id)->sum('amount_minor');

            if ($amount <= 0 || $amount > $payment->amount_minor - $refunded) {
                throw ValidationException::withMessages(['amount' => __('You can refund up to :amount on this payment.', ['amount' => $payment->amount_minor - $refunded])]);
            }

            $refund = new OrderRefund;
            $refund->forceFill([
                'order_payment_id' => $payment->id, 'user_id' => $by?->id, 'status' => 'succeeded',
                'amount_minor' => $amount, 'reason' => mb_substr($reason, 0, 255), 'reason_id' => $reasonId,
            ])->save();

            $order = Order::query()->lockForUpdate()->findOrFail($payment->order_id);
            $order->forceFill(['refunded_minor' => $order->refunded_minor + $amount])->save();
            $this->refreshStatus($order);

            activity('orders')->causedBy($by)->performedOn($order)->event('order.refunded')->withProperties(['amount' => $amount, 'reason' => $reason])->log('Refund');
            DB::afterCommit(fn () => OrderRefunded::dispatch($order));

            return $refund;
        });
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
