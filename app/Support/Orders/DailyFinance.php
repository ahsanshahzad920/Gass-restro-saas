<?php

declare(strict_types=1);

namespace App\Support\Orders;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\OrderRefund;
use App\Models\PosSession;
use Illuminate\Support\Facades\DB;

/**
 * One branch, one business day: sales, discounts, tax, tips, refunds, takings by method,
 * and the cash that should be in the drawers. Cash movements (pay-ins and pay-outs) are added by the POS module.
 */
final class DailyFinance
{
    /** @return array<string, mixed> */
    public static function for(Branch $branch, string $date): array
    {
        $orders = Order::query()->where('branch_id', $branch->id)->where('business_date', $date);
        $kept = (clone $orders)->where('status', '!=', OrderStatus::Cancelled);
        $orderIds = (clone $orders)->pluck('id');

        $methods = OrderPayment::query()->whereIn('order_id', $orderIds)->where('status', PaymentStatus::Paid)
            ->selectRaw('method, sum(amount_minor) as total, count(*) as count')->groupBy('method')->get()
            ->mapWithKeys(fn ($row) => [(string) $row->getAttribute('method') => ['total' => (int) $row->getAttribute('total'), 'count' => (int) $row->getAttribute('count')]])->all();

        $refunds = OrderRefund::query()->whereHas('orderPayment', fn ($q) => $q->whereIn('order_id', $orderIds))->with('orderPayment')->get();
        $cashRefunds = (int) $refunds->filter(fn ($r) => $r->orderPayment?->method === 'cash')->sum('amount_minor');

        $sessions = PosSession::query()->where('branch_id', $branch->id)->whereDate('opened_at', '>=', $date)->whereDate('opened_at', '<=', date('Y-m-d', strtotime($date.' +1 day')))->get();
        $floats = (int) $sessions->sum('opening_float_minor');
        $movements = class_exists(CashMovement::class)
            ? (int) CashMovement::query()->whereIn('pos_session_id', $sessions->modelKeys())->get()->sum(fn ($m) => $m->type === 'in' ? $m->amount_minor : -$m->amount_minor)
            : 0;

        return [
            'orders' => (clone $kept)->count(),
            'cancelled' => (clone $orders)->where('status', OrderStatus::Cancelled)->count(),
            'gross' => (int) (clone $kept)->sum('subtotal_minor'),
            'discounts' => (int) (clone $kept)->sum('discount_minor'),
            'tax' => (int) (clone $kept)->sum(DB::raw('tax_minor + tax_included_minor')),
            'tips' => (int) (clone $kept)->sum('tip_minor'),
            'net' => (int) (clone $kept)->sum('total_minor'),
            'refunds' => (int) $refunds->sum('amount_minor'),
            'methods' => $methods,
            'floats' => $floats,
            'cash_movements' => $movements,
            'expected_cash' => $floats + ($methods['cash']['total'] ?? 0) - $cashRefunds + $movements,
        ];
    }
}
