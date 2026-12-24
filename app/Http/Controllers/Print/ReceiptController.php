<?php

declare(strict_types=1);

namespace App\Http\Controllers\Print;

use App\Models\Order;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Dedicated, minimal print views for thermal printers — no Filament layout, sidebar, topbar, banners,
 * notifications or Livewire. The POS loads these in a hidden iframe and prints that, so the receipt
 * never inherits back-office markup and prints as one continuous strip (never two pages).
 */
final class ReceiptController
{
    /** Allowed thermal paper widths; default 80mm (58mm via ?paper=58). */
    private function width(Request $request): int
    {
        return (string) $request->query('paper') === '58' ? 58 : 80;
    }

    public function receipt(Request $request, string $order): View
    {
        // Resolve inside the request (tenancy is up by now) rather than via implicit binding, which can
        // run before the tenant scope is applied.
        $order = Order::query()->with(['items.addons', 'taxes', 'payments', 'branch', 'customer', 'createdBy'])->findOrFail($order);

        return view('print.receipt', [
            'order' => $order,
            'width' => $this->width($request),
            'preview' => $request->boolean('preview'),
            'reprint' => $request->boolean('reprint'),
        ]);
    }

    public function kitchen(Request $request, string $order): View
    {
        $order = Order::query()->with(['items.addons', 'branch', 'createdBy'])->findOrFail($order);

        return view('print.kitchen-ticket', [
            'order' => $order,
            'width' => $this->width($request),
            'preview' => $request->boolean('preview'),
            'station' => $request->query('station'),
        ]);
    }
}
