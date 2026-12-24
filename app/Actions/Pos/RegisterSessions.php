<?php

declare(strict_types=1);

namespace App\Actions\Pos;

use App\Enums\PaymentStatus;
use App\Models\CashMovement;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\OrderRefund;
use App\Models\PosSession;
use App\Models\Register;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Open a till with a float, move cash in and out, and close it with a count and the difference. */
final class RegisterSessions
{
    public function open(Register $register, int $float, User $by): PosSession
    {
        return DB::transaction(function () use ($register, $float, $by): PosSession {
            $register = Register::query()->lockForUpdate()->findOrFail($register->id);

            if ($register->openSession() !== null) {
                throw ValidationException::withMessages(['register' => __('This register is already open.')]);
            }

            $session = new PosSession;
            $session->forceFill([
                'branch_id' => $register->branch_id, 'register_id' => $register->id, 'opened_by_id' => $by->id,
                'opening_float_minor' => max(0, $float), 'opened_at' => now(),
            ])->save();
            activity('pos')->causedBy($by)->performedOn($session)->event('register.opened')->withProperties(['float' => $float])->log('Register opened');

            return $session;
        });
    }

    public function move(PosSession $session, string $type, int $amount, ?int $reasonId, ?string $note, User $by): CashMovement
    {
        if ($session->closed_at !== null || ! in_array($type, ['in', 'out'], true) || $amount <= 0) {
            throw ValidationException::withMessages(['amount' => __('Enter an amount for an open register.')]);
        }

        return CashMovement::query()->create(['pos_session_id' => $session->id, 'type' => $type, 'amount_minor' => $amount, 'reason_id' => $reasonId, 'note' => $note, 'user_id' => $by->id]);
    }

    /**
     * The X (mid-shift) / Z (close) figures for a session: float and cash flow for the drawer, plus the
     * full takings breakdown for the Z report — tips, discounts, refunds by method, sales by order type
     * and takings by payment method.
     *
     * @return array<string, mixed>
     */
    public function report(PosSession $session): array
    {
        $orders = Order::query()->where('pos_session_id', $session->id)->get(['id', 'type', 'total_minor', 'tip_minor', 'discount_minor']);
        $orderIds = $orders->pluck('id');
        $payments = OrderPayment::query()->whereIn('order_id', $orderIds)->where('status', PaymentStatus::Paid)->get();
        $refunds = OrderRefund::query()->whereIn('order_payment_id', $payments->modelKeys())->get();
        $methodOf = $payments->pluck('method', 'id');

        $cash = (int) $payments->where('method', 'cash')->sum('amount_minor');
        $cashRefunds = (int) $refunds->filter(fn ($r) => $methodOf[$r->order_payment_id] === 'cash')->sum('amount_minor');
        $movements = CashMovement::query()->where('pos_session_id', $session->id)->get();
        $in = (int) $movements->where('type', 'in')->sum('amount_minor');
        $out = (int) $movements->where('type', 'out')->sum('amount_minor');

        $byMethod = fn (\Illuminate\Support\Collection $rows, string $amount) => $rows->groupBy('method')->map(fn ($g) => (int) $g->sum($amount))->all();

        // What's still owed on the session's orders, so Gross sales reconciles with takings:
        // gross = takings (payments − refunds) + unpaid. Captured per order = its payments less its refunds.
        $orderOfPayment = $payments->pluck('order_id', 'id');
        $capturedByOrder = [];
        foreach ($payments as $payment) {
            $capturedByOrder[$payment->order_id] = ($capturedByOrder[$payment->order_id] ?? 0) + (int) $payment->amount_minor;
        }
        foreach ($refunds as $refund) {
            $orderId = $orderOfPayment[$refund->order_payment_id] ?? null;
            if ($orderId !== null) {
                $capturedByOrder[$orderId] = ($capturedByOrder[$orderId] ?? 0) - (int) $refund->amount_minor;
            }
        }
        $unpaid = 0;
        $unpaidOrders = 0;
        foreach ($orders as $order) {
            $due = (int) $order->total_minor - ($capturedByOrder[$order->id] ?? 0);
            if ($due > 0) {
                $unpaid += $due;
                $unpaidOrders++;
            }
        }

        $gross = (int) $orders->sum('total_minor');
        $discounts = (int) $orders->sum('discount_minor');
        $refundsTotal = (int) $refunds->sum('amount_minor');

        return [
            'float' => $session->opening_float_minor, 'cash_sales' => $cash, 'cash_refunds' => $cashRefunds, 'movements_in' => $in, 'movements_out' => $out,
            'expected' => $session->opening_float_minor + $cash - $cashRefunds + $in - $out,
            'card' => (int) $payments->where('method', 'card')->sum('amount_minor'), 'orders' => $orders->count(),
            // Z report extras.
            'gross_sales' => $gross,
            'tips' => (int) $orders->sum('tip_minor'),
            'discounts' => $discounts,
            'refunds_total' => $refundsTotal,
            'net_sales' => $gross - $discounts - $refundsTotal,
            'unpaid' => $unpaid,
            'unpaid_orders' => $unpaidOrders,
            'payments_by_method' => $byMethod($payments, 'amount_minor'),
            'refunds_by_method' => $refunds->groupBy(fn ($r) => $methodOf[$r->order_payment_id] ?? 'other')->map(fn ($g) => (int) $g->sum('amount_minor'))->all(),
            'sales_by_type' => $orders->groupBy('type')->map(fn ($g) => (int) $g->sum('total_minor'))->mapWithKeys(fn ($t, $k) => [(string) ($k instanceof \BackedEnum ? $k->value : $k) => $t])->all(),
            'denominations' => (array) ($session->denominations ?? []),
        ];
    }

    /** @param array<int|string, int>|null $denominations note/coin minor value => count counted into the drawer */
    public function close(PosSession $session, int $counted, User $by, ?string $notes = null, ?array $denominations = null): PosSession
    {
        return DB::transaction(function () use ($session, $counted, $by, $notes, $denominations): PosSession {
            $session = PosSession::query()->lockForUpdate()->findOrFail($session->id);

            if ($session->closed_at !== null) {
                throw ValidationException::withMessages(['counted' => __('This register is already closed.')]);
            }

            // A denomination tally, when given, is the source of truth for the counted total.
            $tally = $denominations === null ? null : array_filter(array_map(intval(...), $denominations), fn ($n) => $n > 0);
            if ($tally) {
                $counted = array_sum(array_map(fn ($value, $n) => (int) $value * $n, array_keys($tally), $tally));
            }

            $expected = $this->report($session)['expected'];
            $session->forceFill([
                'closed_by_id' => $by->id, 'closed_at' => now(), 'expected_cash_minor' => $expected,
                'counted_cash_minor' => $counted, 'variance_minor' => $counted - $expected, 'notes' => $notes,
                'denominations' => $tally ?: null,
            ])->save();
            activity('pos')->causedBy($by)->performedOn($session)->event('register.closed')->withProperties(['expected' => $expected, 'counted' => $counted])->log('Register closed');

            return $session;
        });
    }
}
