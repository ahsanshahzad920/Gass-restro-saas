<?php

declare(strict_types=1);

namespace App\Support\Reports;

use App\Actions\Pos\RegisterSessions;
use App\Enums\ReservationStatus;
use App\Models\CashMovement;
use App\Models\GiftCard;
use App\Models\GiftCardBatch;
use App\Models\GiftCardTransaction;
use App\Models\Ingredient;
use App\Models\Order;
use App\Models\PosSession;
use App\Models\Purchase;
use App\Models\Register;
use App\Models\Reservation;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Support\Branches\LocalTime;
use App\Support\Dashboard\GiftCardWidgets;
use Illuminate\Database\Eloquent\Collection;

/** POS, gift card, inventory and reservation reports. */
final class OperationsReports
{
    /** @return list<Report> */
    public static function all(): array
    {
        $num = fn (float $v): string => rtrim(rtrim(number_format($v, 3, '.', ''), '0'), '.');

        return [
            // POS
            new Report('register_summary', 'pos', __('Register summary'), [
                'register' => [__('Register'), 'text'], 'opened' => [__('Opened'), 'text'], 'closed' => [__('Closed'), 'text'], 'orders' => [__('Orders'), 'number'], 'float' => [__('Float'), 'money'],
                'cash' => [__('Cash sales'), 'money'], 'card' => [__('Card'), 'money'], 'expected' => [__('Expected cash'), 'money'], 'counted' => [__('Counted'), 'money'], 'variance' => [__('Difference'), 'money'],
            ], fn (ReportFilters $f): array => PosSession::query()->whereNotNull('register_id')->whereBetween('opened_at', $f->between())->when($f->branchId, fn ($q) => $q->where('branch_id', $f->branchId))->orderBy('opened_at')->get()
                ->map(function (PosSession $s) {
                    $r = app(RegisterSessions::class)->report($s);

                    return ['register' => (string) Register::withTrashed()->whereKey($s->getAttribute('register_id'))->value('name'), 'opened' => LocalTime::of($s->opened_at)?->format('d M H:i'), 'closed' => LocalTime::of($s->closed_at)?->format('d M H:i') ?? __('Open'),
                        'orders' => $r['orders'], 'float' => $r['float'], 'cash' => $r['cash_sales'], 'card' => $r['card'], 'expected' => $r['expected'], 'counted' => (int) $s->counted_cash_minor, 'variance' => (int) $s->getAttribute('variance_minor')];
                })->all(), null, 'pos'),
            new Report('cash_movements', 'pos', __('Cash movements'), ['when' => [__('When'), 'text'], 'type' => [__('Direction'), 'text'], 'amount' => [__('Amount'), 'money'], 'reason' => [__('Reason'), 'text'], 'note' => [__('Note'), 'text'], 'by' => [__('By'), 'text']],
                fn (ReportFilters $f): array => CashMovement::query()->with(['reason', 'user', 'posSession'])->whereBetween('created_at', $f->between())
                    ->when($f->branchId, fn ($q) => $q->whereHas('posSession', fn ($s) => $s->where('branch_id', $f->branchId)))->latest()->get()
                    ->map(fn ($m) => ['when' => LocalTime::of($m->created_at)?->format('d M H:i'), 'type' => $m->type === 'in' ? __('In') : __('Out'), 'amount' => $m->amount_minor, 'reason' => $m->reason?->label, 'note' => $m->note, 'by' => $m->user?->name])->all(), null, 'pos'),

            // Gift cards
            new Report('gc_sales', 'giftcards', __('Gift card sales'), ['day' => [__('Day'), 'text'], 'cards' => [__('Cards sold'), 'number'], 'value' => [__('Value'), 'money']],
                fn (ReportFilters $f): array => GiftCardTransaction::query()->where('type', 'issue')->whereBetween('created_at', $f->between())->get()->groupBy(fn ($t) => $t->created_at->toDateString())
                    ->map(fn ($rows, $day) => ['day' => $day, 'cards' => $rows->count(), 'value' => (int) $rows->sum('amount_minor')])->sortKeys()->values()->all(),
                Report::bars('day', 'value', 'Value', true), 'growth'),
            new Report('gc_redemptions', 'giftcards', __('Gift card redemptions'), ['day' => [__('Day'), 'text'], 'count' => [__('Redemptions'), 'number'], 'value' => [__('Value'), 'money']],
                fn (ReportFilters $f): array => GiftCardTransaction::query()->where('type', 'redeem')->whereBetween('created_at', $f->between())->get()->groupBy(fn ($t) => $t->created_at->toDateString())
                    ->map(fn ($rows, $day) => ['day' => $day, 'count' => $rows->count(), 'value' => (int) -$rows->sum('amount_minor')])->sortKeys()->values()->all(),
                Report::bars('day', 'value', 'Value', true), 'growth'),
            new Report('gc_outstanding', 'giftcards', __('Outstanding balance'), ['code' => [__('Card'), 'text'], 'issued' => [__('Issued'), 'money'], 'balance' => [__('Balance'), 'money'], 'expires' => [__('Expires'), 'text']],
                fn (): array => GiftCard::query()->where('status', 'active')->where('balance_minor', '>', 0)->orderByDesc('balance_minor')->get()
                    ->map(fn ($c) => ['code' => $c->code, 'issued' => $c->initial_minor, 'balance' => $c->balance_minor, 'expires' => $c->expires_on?->toDateString() ?? __('Never')])->all(), null, 'growth'),
            new Report('gc_liability', 'giftcards', __('Liability'), ['status' => [__('Status'), 'text'], 'cards' => [__('Cards'), 'number'], 'issued' => [__('Issued'), 'money'], 'balance' => [__('Unspent'), 'money']],
                fn (): array => GiftCard::query()->selectRaw('status, count(*) as cards, sum(initial_minor) as issued, sum(balance_minor) as balance')->groupBy('status')->toBase()->get()
                    ->map(fn ($r) => ['status' => __(ucfirst((string) $r->status)), 'cards' => (int) $r->cards, 'issued' => (int) $r->issued, 'balance' => (int) $r->balance])->all(), null, 'growth'),
            new Report('gc_expiry', 'giftcards', __('Expiry'), ['code' => [__('Card'), 'text'], 'expires' => [__('Expires'), 'text'], 'balance' => [__('Balance'), 'money'], 'status' => [__('Status'), 'text']],
                fn (ReportFilters $f): array => GiftCard::query()->whereNotNull('expires_on')->whereBetween('expires_on', [$f->from->toDateString(), $f->until->addYear()->toDateString()])->orderBy('expires_on')->get()
                    ->map(fn ($c) => ['code' => $c->code, 'expires' => $c->expires_on?->toDateString(), 'balance' => $c->balance_minor, 'status' => __(ucfirst($c->status))])->all(), null, 'growth'),
            new Report('gc_transactions', 'giftcards', __('Transactions'), ['when' => [__('When'), 'text'], 'card' => [__('Card'), 'text'], 'kind' => [__('What'), 'text'], 'amount' => [__('Change'), 'money'], 'balance' => [__('Balance'), 'money']],
                fn (ReportFilters $f): array => GiftCardTransaction::query()->with('giftCard')->whereBetween('created_at', $f->between())->latest()->get()
                    ->map(fn ($t) => ['when' => LocalTime::of($t->created_at)?->format('d M H:i'), 'card' => $t->giftCard?->code, 'kind' => GiftCardWidgets::kind($t), 'amount' => $t->amount_minor, 'balance' => $t->balance_after])->all(), null, 'growth'),
            new Report('gc_branches', 'giftcards', __('Branch performance'), ['branch' => [__('Branch'), 'text'], 'count' => [__('Redemptions'), 'number'], 'value' => [__('Redeemed'), 'money']],
                fn (ReportFilters $f): array => GiftCardTransaction::query()->where('type', 'redeem')->whereNotNull('order_id')->whereBetween('created_at', $f->between())->get()
                    ->groupBy(fn ($t) => (string) Order::query()->whereKey($t->order_id)->first()?->branch?->name)
                    ->map(fn ($rows, $b) => ['branch' => $b ?: '—', 'count' => $rows->count(), 'value' => (int) -$rows->sum('amount_minor')])->values()->all(), null, 'growth'),
            new Report('gc_batches', 'giftcards', __('Batches'), ['name' => [__('Batch'), 'text'], 'cards' => [__('Cards'), 'number'], 'value' => [__('Value of each'), 'money'], 'issued' => [__('Issued'), 'money'], 'unspent' => [__('Unspent'), 'money']],
                fn (): array => GiftCardBatch::query()->withCount('cards')->withSum('cards', 'balance_minor')->latest()->get()
                    ->map(fn ($b) => ['name' => $b->name, 'cards' => (int) $b->getAttribute('cards_count'), 'value' => $b->value_minor, 'issued' => $b->value_minor * (int) $b->getAttribute('cards_count'), 'unspent' => (int) $b->getAttribute('cards_sum_balance_minor')])->all(), null, 'growth'),

            // Inventory
            new Report('ingredient_usage', 'inventory', __('Ingredient usage'), ['name' => [__('Ingredient'), 'text'], 'used' => [__('Used by sales'), 'number'], 'wasted' => [__('Wasted'), 'number'], 'received' => [__('Received'), 'number'], 'unit' => [__('Unit'), 'text'], 'cost' => [__('Cost of use'), 'money']],
                fn (ReportFilters $f): array => StockMovement::query()->with('ingredient.unit')->whereBetween('created_at', $f->between())->when($f->branchId, fn ($q) => $q->where('branch_id', $f->branchId))->get()->groupBy('ingredient_id')
                    ->map(fn ($m) => ['name' => $m->first()->ingredient?->name, 'unit' => $m->first()->ingredient?->unit?->symbol,
                        'used' => -(float) $m->whereIn('type', ['sale', 'sale_reversal'])->sum(fn ($x) => (float) $x->quantity), 'wasted' => -(float) $m->where('type', 'waste')->sum(fn ($x) => (float) $x->quantity),
                        'received' => (float) $m->where('type', 'purchase')->sum(fn ($x) => (float) $x->quantity),
                        'cost' => (int) round(-$m->whereIn('type', ['sale', 'sale_reversal'])->sum(fn ($x) => (float) $x->quantity * (int) $x->unit_cost_minor))])->sortByDesc('cost')->values()->all(), null, 'inventory'),
            new Report('low_stock', 'inventory', __('Low stock'), ['name' => [__('Ingredient'), 'text'], 'branch' => [__('Branch'), 'text'], 'stock' => [__('In stock'), 'text'], 'reorder' => [__('Reorder level'), 'text']],
                fn (ReportFilters $f): array => StockLevel::query()->with(['ingredient.unit', 'branch'])->when($f->branchId, fn ($q) => $q->where('branch_id', $f->branchId))->get()
                    ->filter(fn ($l) => $l->ingredient !== null && (float) $l->ingredient->reorder_level > 0 && (float) $l->quantity <= (float) $l->ingredient->reorder_level)
                    ->map(fn ($l) => ['name' => $l->ingredient?->name, 'branch' => $l->branch?->name, 'stock' => $num((float) $l->quantity).' '.$l->ingredient?->unit?->symbol, 'reorder' => $num((float) $l->ingredient?->reorder_level).' '.$l->ingredient?->unit?->symbol])->values()->all(), null, 'inventory'),
            new Report('stock_valuation', 'inventory', __('Stock valuation'), ['name' => [__('Ingredient'), 'text'], 'stock' => [__('On hand'), 'text'], 'cost' => [__('Cost per unit'), 'money'], 'value' => [__('Value'), 'money']],
                fn (ReportFilters $f): array => Ingredient::query()->with(['unit', 'levels' => fn ($q) => $q->when($f->branchId, fn ($q) => $q->where('branch_id', $f->branchId))])->orderBy('name')->get()
                    ->map(fn ($i) => ['name' => $i->name, 'stock' => $num((float) $i->levels->sum(fn ($l) => (float) $l->quantity)).' '.$i->unit?->symbol, 'cost' => $i->cost_minor, 'value' => (int) round(max(0, (float) $i->levels->sum(fn ($l) => (float) $l->quantity)) * $i->cost_minor)])
                    ->sortByDesc('value')->values()->all(), null, 'inventory'),
            new Report('purchases_by_supplier', 'inventory', __('Purchases by supplier'), ['supplier' => [__('Supplier'), 'text'], 'orders' => [__('Deliveries'), 'number'], 'spend' => [__('Spend'), 'money']],
                fn (ReportFilters $f): array => Purchase::query()->where('status', 'received')->whereBetween('received_at', $f->between())->when($f->branchId, fn ($q) => $q->where('branch_id', $f->branchId))
                    ->selectRaw('supplier_id, count(*) as orders, sum(total_minor) as spend')->groupBy('supplier_id')->orderByDesc('spend')->toBase()->get()
                    ->map(fn ($r) => ['supplier' => (string) Supplier::withTrashed()->whereKey($r->supplier_id)->value('name'), 'orders' => (int) $r->orders, 'spend' => (int) $r->spend])->all(), Report::bars('supplier', 'spend', 'Spend', true), 'inventory'),
            new Report('waste', 'inventory', __('Waste and adjustments'), ['when' => [__('When'), 'text'], 'name' => [__('Ingredient'), 'text'], 'type' => [__('What'), 'text'], 'change' => [__('Change'), 'text'], 'value' => [__('Value'), 'money'], 'reason' => [__('Reason'), 'text']],
                fn (ReportFilters $f): array => StockMovement::query()->with(['ingredient.unit', 'reason'])->whereIn('type', ['waste', 'adjustment', 'count'])->whereBetween('created_at', $f->between())
                    ->when($f->branchId, fn ($q) => $q->where('branch_id', $f->branchId))->latest()->get()
                    ->map(fn ($m) => ['when' => LocalTime::of($m->created_at)?->format('d M H:i'), 'name' => $m->ingredient?->name, 'type' => __(ucfirst($m->type)), 'change' => $num((float) $m->quantity).' '.$m->ingredient?->unit?->symbol,
                        'value' => (int) round((float) $m->quantity * (int) ($m->unit_cost_minor ?? $m->ingredient->cost_minor ?? 0)), 'reason' => $m->reason?->label])->all(), null, 'inventory'),

            // Reservations
            new Report('bookings_by_day', 'reservations', __('Bookings by day'), ['day' => [__('Day'), 'text'], 'bookings' => [__('Bookings'), 'number'], 'guests' => [__('Guests'), 'number']],
                fn (ReportFilters $f): array => self::bookings($f)->groupBy(fn ($r) => $r->starts_at->toDateString())
                    ->map(fn ($rows, $d) => ['day' => $d, 'bookings' => $rows->count(), 'guests' => (int) $rows->sum('party_size')])->sortKeys()->values()->all(), Report::bars('day', 'guests', 'Guests'), 'reservations'),
            new Report('bookings_by_hour', 'reservations', __('Bookings by hour'), ['hour' => [__('Hour'), 'text'], 'bookings' => [__('Bookings'), 'number'], 'guests' => [__('Guests'), 'number']],
                fn (ReportFilters $f): array => self::bookings($f)->groupBy(fn ($r) => $r->starts_at->setTimezone(tenant()->timezone ?? 'UTC')->format('H:00'))
                    ->map(fn ($rows, $h) => ['hour' => $h, 'bookings' => $rows->count(), 'guests' => (int) $rows->sum('party_size')])->sortKeys()->values()->all(), Report::bars('hour', 'bookings', 'Bookings'), 'reservations'),
            new Report('no_shows', 'reservations', __('No-shows and cancellations'), ['day' => [__('Day'), 'text'], 'bookings' => [__('Bookings'), 'number'], 'no_shows' => [__('No-shows'), 'number'], 'cancelled' => [__('Cancelled'), 'number'], 'rate' => [__('No-show rate'), 'percent']],
                fn (ReportFilters $f): array => self::bookings($f)->groupBy(fn ($r) => $r->starts_at->toDateString())->map(fn ($rows, $d) => [
                    'day' => $d, 'bookings' => $rows->count(), 'no_shows' => $rows->where('status', ReservationStatus::NoShow)->count(), 'cancelled' => $rows->where('status', ReservationStatus::Canceled)->count(),
                    'rate' => $rows->count() ? round($rows->where('status', ReservationStatus::NoShow)->count() / $rows->count() * 100, 1) : 0,
                ])->sortKeys()->values()->all(), null, 'reservations'),
            new Report('party_size', 'reservations', __('Average party size'), ['day' => [__('Day'), 'text'], 'bookings' => [__('Bookings'), 'number'], 'average' => [__('Average party'), 'number']],
                fn (ReportFilters $f): array => self::bookings($f)->groupBy(fn ($r) => $r->starts_at->toDateString())
                    ->map(fn ($rows, $d) => ['day' => $d, 'bookings' => $rows->count(), 'average' => round((float) $rows->avg('party_size'), 1)])->sortKeys()->values()->all(), null, 'reservations'),
        ];
    }

    /** @return Collection<int, Reservation> */
    private static function bookings(ReportFilters $f): Collection
    {
        return Reservation::query()->whereBetween('starts_at', $f->between())->when($f->branchId, fn ($q) => $q->where('branch_id', $f->branchId))->get();
    }
}
