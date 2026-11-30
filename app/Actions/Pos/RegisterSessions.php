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

    /** @return array{float: int, cash_sales: int, cash_refunds: int, movements_in: int, movements_out: int, expected: int, card: int, orders: int} */
    public function report(PosSession $session): array
    {
        $orderIds = Order::query()->where('pos_session_id', $session->id)->pluck('id');
        $payments = OrderPayment::query()->whereIn('order_id', $orderIds)->where('status', PaymentStatus::Paid)->get();
        $cash = (int) $payments->where('method', 'cash')->sum('amount_minor');
        $refunds = (int) OrderRefund::query()->whereIn('order_payment_id', $payments->where('method', 'cash')->modelKeys())->sum('amount_minor');
        $movements = CashMovement::query()->where('pos_session_id', $session->id)->get();
        $in = (int) $movements->where('type', 'in')->sum('amount_minor');
        $out = (int) $movements->where('type', 'out')->sum('amount_minor');

        return [
            'float' => $session->opening_float_minor, 'cash_sales' => $cash, 'cash_refunds' => $refunds, 'movements_in' => $in, 'movements_out' => $out,
            'expected' => $session->opening_float_minor + $cash - $refunds + $in - $out,
            'card' => (int) $payments->where('method', 'card')->sum('amount_minor'), 'orders' => $orderIds->count(),
        ];
    }

    public function close(PosSession $session, int $counted, User $by, ?string $notes = null): PosSession
    {
        return DB::transaction(function () use ($session, $counted, $by, $notes): PosSession {
            $session = PosSession::query()->lockForUpdate()->findOrFail($session->id);

            if ($session->closed_at !== null) {
                throw ValidationException::withMessages(['counted' => __('This register is already closed.')]);
            }

            $expected = $this->report($session)['expected'];
            $session->forceFill([
                'closed_by_id' => $by->id, 'closed_at' => now(), 'expected_cash_minor' => $expected,
                'counted_cash_minor' => $counted, 'variance_minor' => $counted - $expected, 'notes' => $notes,
            ])->save();
            activity('pos')->causedBy($by)->performedOn($session)->event('register.closed')->withProperties(['expected' => $expected, 'counted' => $counted])->log('Register closed');

            return $session;
        });
    }
}
