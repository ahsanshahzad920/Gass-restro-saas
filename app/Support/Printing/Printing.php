<?php

declare(strict_types=1);

namespace App\Support\Printing;

use App\Filament\Restaurant\Concerns\Money;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Printer;
use App\Models\PrintJob;
use App\Support\Branches\LocalTime;
use Illuminate\Support\Collection;

/**
 * Turns orders into print jobs: kitchen tickets for each kitchen printer (only its categories) and a
 * receipt when the order is paid. Jobs are plain text laid out for 58 or 80 mm paper; the agent
 * sends them to the printer as ESC/POS. With no printer set up nothing is queued and the POS uses
 * the browser's print dialog.
 */
final class Printing
{
    /** @param Collection<int, OrderItem>|null $items Only these items (a new round), or the whole order. */
    public function kitchen(Order $order, ?Collection $items = null): int
    {
        $items ??= $order->items()->with('addons')->get();
        $categoryOf = MenuItem::withTrashed()->whereKey($items->pluck('menu_item_id'))->pluck('menu_category_id', 'id');
        $made = 0;

        foreach (Printer::query()->where('branch_id', $order->branch_id)->where('type', 'kitchen')->where('is_active', true)->get() as $printer) {
            $mine = $printer->category_ids ? $items->filter(fn ($i) => in_array((int) ($categoryOf[$i->menu_item_id] ?? 0), array_map(intval(...), $printer->category_ids), true)) : $items;

            if ($mine->isNotEmpty()) {
                PrintJob::query()->create(['printer_id' => $printer->id, 'kind' => 'kitchen', 'order_id' => $order->id, 'content' => $this->kitchenText($order, $mine, $printer), 'status' => 'queued']);
                $made++;
            }
        }

        return $made;
    }

    public function receipt(Order $order): int
    {
        if (PrintJob::query()->where('order_id', $order->id)->where('kind', 'receipt')->exists()) {
            return 0;
        }

        $made = 0;
        foreach (Printer::query()->where('branch_id', $order->branch_id)->where('type', 'receipt')->where('is_active', true)->get() as $printer) {
            PrintJob::query()->create(['printer_id' => $printer->id, 'kind' => 'receipt', 'order_id' => $order->id, 'content' => $this->receiptText($order, $printer), 'status' => 'queued']);
            $made++;
        }

        return $made;
    }

    private function width(Printer $printer): int
    {
        return $printer->paper_mm <= 58 ? 32 : 48;
    }

    private function line(string $left, string $right, int $width): string
    {
        $left = mb_substr($left, 0, max(1, $width - mb_strlen($right) - 1));

        return $left.str_repeat(' ', max(1, $width - mb_strlen($left) - mb_strlen($right))).$right;
    }

    /** @param Collection<int, OrderItem> $items */
    private function kitchenText(Order $order, Collection $items, Printer $printer): string
    {
        $w = $this->width($printer);
        $out = [str_pad('#'.str_pad((string) $order->daily_number, 2, '0', STR_PAD_LEFT), $w, ' ', STR_PAD_BOTH),
            $this->line(__(ucfirst(str_replace('_', ' ', $order->type->value))).($order->table_name ? ' · '.$order->table_name : ''), now()->format('H:i'), $w), str_repeat('-', $w)];

        foreach ($items as $item) {
            $out[] = $item->quantity.' x '.$item->name;
            foreach ($item->addons as $addon) {
                $out[] = '   + '.$addon->name;
            }
            if ($item->notes) {
                $out[] = '   "'.$item->notes.'"';
            }
        }

        if ($order->notes) {
            $out[] = str_repeat('-', $w);
            $out[] = $order->notes;
        }

        return implode("\n", $out)."\n\n\n";
    }

    private function receiptText(Order $order, Printer $printer): string
    {
        $order->loadMissing(['items', 'taxes', 'payments', 'branch']);
        $w = $this->width($printer);
        $out = [str_pad((string) tenant()?->getAttribute('name'), $w, ' ', STR_PAD_BOTH), str_pad((string) $order->branch?->name, $w, ' ', STR_PAD_BOTH)];

        if ($order->branch?->tax_number) {
            $out[] = str_pad('ABN '.$order->branch->tax_number, $w, ' ', STR_PAD_BOTH);
        }
        $out[] = str_pad(__('TAX INVOICE'), $w, ' ', STR_PAD_BOTH);
        $out[] = $this->line($order->reference ?? '', LocalTime::of($order->placed_at)?->format('d/m/Y H:i') ?? '', $w);
        $out[] = str_repeat('-', $w);

        foreach ($order->items as $item) {
            $out[] = $this->line($item->quantity.' x '.$item->name, Money::format($item->total_minor), $w);
        }

        $out[] = str_repeat('-', $w);
        if ($order->discount_minor > 0) {
            $out[] = $this->line(__('Discount'), '-'.Money::format($order->discount_minor), $w);
        }
        $out[] = $this->line(__('TOTAL'), Money::format($order->total_minor), $w);
        foreach ($order->taxes as $tax) {
            $out[] = $this->line($tax->name.($tax->is_inclusive ? ' '.__('included') : ''), Money::format($tax->amount_minor), $w);
        }
        foreach ($order->payments as $payment) {
            $out[] = $this->line(__(ucfirst(str_replace('_', ' ', $payment->method))), Money::format($payment->amount_minor), $w);
        }
        if ($order->branch?->receipt_footer) {
            $out[] = '';
            $out[] = $order->branch->receipt_footer;
        }

        return implode("\n", $out)."\n\n\n";
    }
}
