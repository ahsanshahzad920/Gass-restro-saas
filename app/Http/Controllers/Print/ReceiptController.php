<?php

declare(strict_types=1);

namespace App\Http\Controllers\Print;

use App\Actions\Pos\RegisterSessions;
use App\Models\Order;
use App\Models\PosSession;
use App\Models\Register;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Dedicated, minimal print views for thermal printers — no Filament layout, sidebar, topbar, banners,
 * notifications or Livewire. The POS loads these in a hidden iframe and prints that, so the receipt
 * never inherits back-office markup and prints as one continuous strip (never two pages).
 */
final class ReceiptController
{
    /**
     * Thermal paper width. An explicit ?paper=58|80 wins; otherwise fall back to the register's own
     * setting (each till may print to a different printer), then 80mm.
     */
    private function width(Request $request, ?int $registerWidth = null): int
    {
        $paper = (string) $request->query('paper');
        if ($paper === '58' || $paper === '80') {
            return (int) $paper;
        }

        return $registerWidth === 58 ? 58 : 80;
    }

    /** The paper width set on the register that owns this order's session, if any. */
    private function registerWidthForOrder(?int $posSessionId): ?int
    {
        if ($posSessionId === null) {
            return null;
        }
        $registerId = PosSession::query()->whereKey($posSessionId)->value('register_id');

        return $registerId === null ? null : (int) Register::withTrashed()->whereKey($registerId)->value('paper_width');
    }

    public function receipt(Request $request, string $order): View
    {
        // Resolve inside the request (tenancy is up by now) rather than via implicit binding, which can
        // run before the tenant scope is applied.
        $order = Order::query()->with(['items.addons', 'taxes', 'payments', 'branch', 'customer', 'createdBy'])->findOrFail($order);

        return view('print.receipt', [
            'order' => $order,
            'width' => $this->width($request, $this->registerWidthForOrder($order->pos_session_id)),
            'preview' => $request->boolean('preview'),
            'reprint' => $request->boolean('reprint'),
        ]);
    }

    public function kitchen(Request $request, string $order): View
    {
        $order = Order::query()->with(['items.addons', 'branch', 'createdBy'])->findOrFail($order);

        return view('print.kitchen-ticket', [
            'order' => $order,
            'width' => $this->width($request, $this->registerWidthForOrder($order->pos_session_id)),
            'preview' => $request->boolean('preview'),
            'station' => $request->query('station'),
        ]);
    }

    /** The X (open) / Z (closed) register report as a thermal strip. */
    public function registerReport(Request $request, string $session): View
    {
        $session = PosSession::query()->findOrFail($session);
        $registerWidth = $session->register_id === null ? null : (int) Register::withTrashed()->whereKey($session->register_id)->value('paper_width');

        return view('print.register-report', [
            'session' => $session,
            'report' => app(RegisterSessions::class)->report($session),
            'width' => $this->width($request, $registerWidth),
            'preview' => $request->boolean('preview'),
        ]);
    }
}
