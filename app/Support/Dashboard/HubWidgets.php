<?php

declare(strict_types=1);

namespace App\Support\Dashboard;

use App\Enums\DiningTableStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Filament\Restaurant\Concerns\Money;
use App\Models\Branch;
use App\Models\DiningTable;
use App\Models\GiftCard;
use App\Models\Ingredient;
use App\Models\LoyaltyTransaction;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderPayment;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** The Hub's widgets. Eight are shown by default; the rest are one click away in "Customize". */
final class HubWidgets
{
    /** @return list<Widget> */
    public static function all(): array
    {
        $kpi = fn (string $key, string $label, string $format, callable $value, bool $default = false, ?string $module = null) => new Widget($key, __($label), 'kpi',
            fn (DashboardFilters $f): array => ['value' => $value($f), 'previous' => $value($f->previous()), 'format' => $format], 1, $default, $module);

        return [
            $kpi('total_sales', 'Total sales', 'money', fn (DashboardFilters $f) => (int) $f->orders()->sum('total_minor'), true),
            $kpi('total_orders', 'Total orders', 'number', fn (DashboardFilters $f) => $f->orders()->count(), true),
            new Widget('active_orders', __('Active orders (live)'), 'kpi', fn (DashboardFilters $f): array => [
                'value' => Order::query()->whereIn('branch_id', $f->branchIds)->whereNotIn('status', [OrderStatus::Completed, OrderStatus::Cancelled])->where('placed_at', '>=', now()->subDay())->count(),
                'previous' => null, 'format' => 'number', 'hint' => __('Right now, updates every minute'),
            ], 1, true),
            $kpi('average_order', 'Average order value', 'money', fn (DashboardFilters $f) => ($n = $f->orders()->count()) > 0 ? intdiv((int) $f->orders()->sum('total_minor'), $n) : 0, true),
            new Widget('sales_performance', __('Sales performance'), 'bars', fn (DashboardFilters $f): array => self::performance($f), 2, true),
            new Widget('orders_by_status', __('Orders by status'), 'split', fn (DashboardFilters $f): array => [
                'parts' => Order::query()->whereBetween('business_date', [$f->from->toDateString(), $f->until->toDateString()])->whereIn('branch_id', $f->branchIds)
                    ->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')
                    ->mapWithKeys(fn ($n, $s) => [__(ucfirst(str_replace('_', ' ', (string) $s))) => (int) $n])->all(),
            ], 1, true),
            new Widget('top_products', __('Top selling products'), 'list', fn (DashboardFilters $f): array => [
                'rows' => OrderItem::query()->whereIn('order_id', $f->orders()->select('id'))->selectRaw('name, sum(quantity) as qty, sum(total_minor) as revenue')
                    ->groupBy('name')->orderByDesc('qty')->limit(10)->toBase()->get()->map(fn ($r) => [(string) $r->name, (int) $r->qty.' · '.Money::format((int) $r->revenue)])->all(),
            ], 1, true),
            new Widget('low_stock', __('Low stock alerts'), 'list', fn (DashboardFilters $f): array => [
                'rows' => Ingredient::query()->with(['unit', 'levels' => fn ($l) => $l->whereIn('branch_id', $f->branchIds)])->where('reorder_level', '>', 0)->get()
                    ->filter(fn ($i) => $i->levels->contains(fn ($l) => (float) $l->quantity <= (float) $i->reorder_level))
                    ->map(fn ($i) => [$i->name, rtrim(rtrim((string) $i->levels->min('quantity'), '0'), '.').' '.$i->unit?->symbol])->values()->all(),
                'empty' => __('Nothing is running low.'),
            ], 1, true, 'inventory'),
            new Widget('negative_stock', __('Negative stock'), 'kpi', fn (DashboardFilters $f): array => [
                'value' => \App\Models\StockLevel::query()->whereIn('branch_id', $f->branchIds)->where('quantity', '<', 0)->count(),
                'previous' => null, 'format' => 'number', 'hint' => __('Oversold — more used than received'),
            ], 1, true, 'inventory'),
            new Widget('sales_by_type', __('Sales by order type'), 'split', fn (DashboardFilters $f): array => [
                'parts' => $f->orders()->selectRaw('type, sum(total_minor) as t')->groupBy('type')->pluck('t', 'type')->mapWithKeys(fn ($t, $k) => [__(ucfirst(str_replace('_', ' ', (string) $k))) => (int) $t])->all(), 'money' => true,
            ]),
            new Widget('sales_by_payment', __('Sales by payment method'), 'split', fn (DashboardFilters $f): array => [
                'parts' => OrderPayment::query()->whereIn('order_id', $f->orders()->select('id'))->where('status', PaymentStatus::Paid)->selectRaw('method, sum(amount_minor) as t')
                    ->groupBy('method')->pluck('t', 'method')->mapWithKeys(fn ($t, $k) => [__(ucfirst(str_replace('_', ' ', (string) $k))) => (int) $t])->all(), 'money' => true,
            ]),
            new Widget('sales_by_hour', __('Sales by hour'), 'bars', fn (DashboardFilters $f): array => self::byHour($f), 2),
            new Widget('sales_by_branch', __('Sales by branch'), 'split', fn (DashboardFilters $f): array => [
                'parts' => $f->orders()->selectRaw('branch_id, sum(total_minor) as t')->groupBy('branch_id')->pluck('t', 'branch_id')
                    ->mapWithKeys(fn ($t, $b) => [(string) Branch::query()->whereKey($b)->value('name') => (int) $t])->all(), 'money' => true,
            ]),
            new Widget('top_categories', __('Top categories'), 'list', fn (DashboardFilters $f): array => [
                'rows' => OrderItem::query()->whereIn('order_id', $f->orders()->select('id'))->selectRaw("coalesce(category_name, '—') as c, sum(total_minor) as t")
                    ->groupBy('category_name')->orderByDesc('t')->limit(8)->toBase()->get()->map(fn ($r) => [(string) $r->c, Money::format((int) $r->t)])->all(),
            ]),
            new Widget('staff_performance', __('Staff performance'), 'list', fn (DashboardFilters $f): array => [
                'rows' => $f->orders()->whereNotNull('created_by_id')->selectRaw('created_by_id, count(*) as n, sum(total_minor) as t')->groupBy('created_by_id')->orderByDesc('t')->limit(8)->toBase()->get()
                    ->map(fn ($r) => [(string) User::query()->whereKey($r->created_by_id)->value('name'), (int) $r->n.' · '.Money::format((int) $r->t)])->all(),
            ]),
            new Widget('tables_in_use', __('Tables in use'), 'kpi', fn (DashboardFilters $f): array => [
                'value' => DiningTable::query()->whereIn('branch_id', $f->branchIds)->where('status', DiningTableStatus::Occupied)->count(), 'previous' => null, 'format' => 'number',
                'hint' => __('of :n tables', ['n' => DiningTable::query()->whereIn('branch_id', $f->branchIds)->where('is_active', true)->count()]),
            ], 1, false, 'floors'),
            new Widget('reservations_today', __('Reservations today'), 'kpi', fn (DashboardFilters $f): array => [
                'value' => Reservation::query()->whereIn('branch_id', $f->branchIds)->whereDate('starts_at', now()->toDateString())->whereNotIn('status', [ReservationStatus::Canceled])->count(), 'previous' => null, 'format' => 'number',
                'hint' => __(':n guests', ['n' => (int) Reservation::query()->whereIn('branch_id', $f->branchIds)->whereDate('starts_at', now()->toDateString())->whereNotIn('status', [ReservationStatus::Canceled])->sum('party_size')]),
            ], 1, false, 'reservations'),
            new Widget('new_vs_returning', __('New vs returning customers'), 'split', fn (DashboardFilters $f): array => self::newVsReturning($f), 1, false, 'growth'),
            $kpi('discounts_given', 'Discounts given', 'money', fn (DashboardFilters $f) => (int) $f->orders()->sum('discount_minor')),
            new Widget('loyalty_points', __('Loyalty points issued / redeemed'), 'split', fn (DashboardFilters $f): array => [
                'parts' => [
                    __('Issued') => (int) LoyaltyTransaction::query()->where('points', '>', 0)->whereBetween('created_at', [$f->from->startOfDay(), $f->until->endOfDay()])->sum('points'),
                    __('Redeemed') => (int) -LoyaltyTransaction::query()->where('type', 'redeem')->whereBetween('created_at', [$f->from->startOfDay(), $f->until->endOfDay()])->sum('points'),
                ],
            ], 1, false, 'growth'),
            new Widget('gift_card_outstanding', __('Gift card balance outstanding'), 'kpi', fn (DashboardFilters $f): array => [
                'value' => (int) GiftCard::query()->where('status', 'active')->sum('balance_minor'), 'previous' => null, 'format' => 'money', 'hint' => __('Unspent balance (liability)'),
            ], 1, false, 'growth'),
        ];
    }

    /** @return array<string, mixed> */
    private static function performance(DashboardFilters $f): array
    {
        $prev = $f->previous();
        $now = $f->orders()->selectRaw('business_date, sum(total_minor) as t, count(*) as n')->groupBy('business_date')->get()->keyBy(fn ($r) => (string) $r->getAttribute('business_date'));
        $before = $prev->orders()->selectRaw('business_date, sum(total_minor) as t')->groupBy('business_date')->pluck('t', 'business_date');
        $labels = [];
        $current = [];
        $previous = [];
        $count = [];

        for ($i = 0; $i < min($f->days(), 31); $i++) {
            $day = $f->from->addDays($i);
            $labels[] = $f->days() > 1 ? $day->format('j M') : __('Today');
            $current[] = (int) ($now[$day->toDateString()]->t ?? 0);
            $previous[] = (int) ($before[$prev->from->addDays($i)->toDateString()] ?? 0);
            $count[] = (int) ($now[$day->toDateString()]->n ?? 0);
        }

        return ['labels' => $labels, 'series' => [__('This period') => $current, __('Previous period') => $previous], 'money' => true, 'orders' => $count];
    }

    /** @return array<string, mixed> */
    private static function byHour(DashboardFilters $f): array
    {
        $rows = $f->orders()->select(['placed_at', 'total_minor', 'branch_id'])->get();
        $hours = array_fill(0, 24, 0);
        foreach ($rows as $order) {
            $hours[(int) $order->placed_at?->setTimezone(tenant()->timezone ?? 'UTC')->format('G')] += $order->total_minor;
        }
        $active = array_filter($hours);
        $first = $active === [] ? 9 : min(array_keys($active));
        $last = $active === [] ? 22 : max(array_keys($active));

        return ['labels' => array_map(fn ($h) => sprintf('%02d:00', $h), range($first, $last)), 'series' => [__('Sales') => array_slice($hours, $first, $last - $first + 1)], 'money' => true];
    }

    /** @return array<string, mixed> */
    private static function newVsReturning(DashboardFilters $f): array
    {
        $customers = $f->orders()->whereNotNull('customer_id')->distinct()->pluck('customer_id');
        $returning = Order::query()->whereIn('customer_id', $customers)->where('business_date', '<', $f->from->toDateString())->distinct()->count(DB::raw('customer_id'));

        return ['parts' => [__('New') => max(0, $customers->count() - $returning), __('Returning') => $returning]];
    }
}
