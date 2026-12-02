<?php

declare(strict_types=1);

namespace App\Support\Dashboard;

use App\Enums\MembershipStatus;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentStatus;
use App\Enums\TenantRole;
use App\Filament\Restaurant\Concerns\Money;
use App\Models\Membership;
use App\Models\MenuCategory;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderPayment;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Numbers for the "Soft Coral" restaurant dashboard, from this restaurant's own orders and payments in its currency.
 * Revenue = order total minus refunds, cancelled orders left out. Runs inside the tenant (Hub page).
 */
final readonly class RestaurantOverview
{
    private const array CLOSED = [OrderStatus::Completed, OrderStatus::Cancelled];

    /** @param list<int> $branchIds */
    public function __construct(public array $branchIds, public CarbonImmutable $from, public CarbonImmutable $until) {}

    /** The restaurant's own timezone: business dates and hours are in it. */
    public static function tz(): string
    {
        return (string) (tenant()?->getAttribute('timezone') ?: config('app.timezone'));
    }

    public function money(int $minor): string
    {
        return Money::format($minor);
    }

    public function short(float|int $minor): string
    {
        $v = $minor / Money::scale();

        return $v >= 1000 ? round($v / 1000, 1).'k' : (string) round($v);
    }

    /** @return Builder<Order> */
    private function orders(): Builder
    {
        return Order::query()->whereIn('branch_id', $this->branchIds)->where('status', '!=', OrderStatus::Cancelled);
    }

    /** @param  Builder<Order>  $q */
    private function revenue(Builder $q): int
    {
        return (int) $q->sum(DB::raw('total_minor - refunded_minor'));
    }

    /** @return array{revenue: int, revenuePrev: int, orders: int, ordersPrev: int, active: int} */
    public function today(): array
    {
        $today = now(self::tz())->toDateString();
        $yesterday = now(self::tz())->subDay()->toDateString();

        return [
            'revenue' => $this->revenue($this->orders()->whereDate('business_date', $today)),
            'revenuePrev' => $this->revenue($this->orders()->whereDate('business_date', $yesterday)),
            'orders' => $this->orders()->whereDate('business_date', $today)->count(),
            'ordersPrev' => $this->orders()->whereDate('business_date', $yesterday)->count(),
            'active' => Order::query()->whereIn('branch_id', $this->branchIds)->whereNotIn('status', self::CLOSED)->count(),
        ];
    }

    /** @return array{labels: list<string>, values: list<int>, current: int, previous: int|null} */
    public function revenueChart(string $view): array
    {
        $labels = [];
        $values = [];
        if ($view === 'yearly') {
            $from = now(self::tz())->startOfYear()->subYears(4);
            $rows = $this->orders()->where('business_date', '>=', $from->toDateString())
                ->selectRaw('year(business_date) as y, sum(total_minor - refunded_minor) as t')->groupBy('y')->pluck('t', 'y');
            for ($y = (int) $from->year; $y <= (int) now(self::tz())->year; $y++) {
                $labels[] = (string) $y;
                $values[] = (int) ($rows[$y] ?? 0);
            }
        } else {
            $from = now(self::tz())->startOfMonth()->subMonths(11);
            $rows = $this->orders()->where('business_date', '>=', $from->toDateString())
                ->selectRaw("date_format(business_date, '%Y-%m') as m, sum(total_minor - refunded_minor) as t")->groupBy('m')->pluck('t', 'm');
            for ($i = 0; $i < 12; $i++) {
                $m = $from->copy()->addMonthsNoOverflow($i);
                $labels[] = $m->format('M');
                $values[] = (int) ($rows[$m->format('Y-m')] ?? 0);
            }
        }
        $n = count($values);

        return ['labels' => $labels, 'values' => $values, 'current' => $values[$n - 1] ?? 0, 'previous' => $n > 1 ? $values[$n - 2] : null];
    }

    /** @return list<array{name: string, share: int, total: int, image: string|null}> Share of sales in the selected period. */
    public function topCategories(): array
    {
        $rows = OrderItem::query()->whereIn('order_id', $this->orders()->whereBetween('business_date', [$this->from->toDateString(), $this->until->toDateString()])->select('id'))
            ->selectRaw("coalesce(category_name, '—') as c, sum(total_minor) as t")->groupBy('c')->orderByDesc('t')->limit(5)->toBase()->get();
        $all = max(1, (int) OrderItem::query()->whereIn('order_id', $this->orders()->whereBetween('business_date', [$this->from->toDateString(), $this->until->toDateString()])->select('id'))->sum('total_minor'));
        $images = MenuCategory::query()->whereIn('name->en', $rows->pluck('c')->all())->get()
            ->mapWithKeys(fn (MenuCategory $c): array => [(string) $c->getTranslation('name', 'en') => $c->getFirstMediaUrl('image') ?: null]);

        return $rows->map(fn (object $r): array => ['name' => (string) $r->c, 'total' => (int) $r->t, 'share' => (int) round((int) $r->t / $all * 100), 'image' => $images[(string) $r->c] ?? null])->values()->all();
    }

    /** @return array{from: CarbonImmutable, until: CarbonImmutable} */
    public static function window(string $period): array
    {
        return match ($period) {
            'weekly' => ['from' => now(self::tz())->subDays(6)->startOfDay()->toImmutable(), 'until' => now(self::tz())->endOfDay()->toImmutable()],
            'monthly' => ['from' => now(self::tz())->startOfMonth()->toImmutable(), 'until' => now(self::tz())->endOfDay()->toImmutable()],
            default => ['from' => now(self::tz())->startOfDay()->toImmutable(), 'until' => now(self::tz())->endOfDay()->toImmutable()],
        };
    }

    /** @return array{bills: int, aov: int, peak: string|null, parts: array<string, int>, total: int} POS overview for a period. */
    public function pos(string $period): array
    {
        ['from' => $from, 'until' => $until] = self::window($period);
        $q = fn () => $this->orders()->whereBetween('business_date', [$from->toDateString(), $until->toDateString()]);
        $bills = $q()->count();
        $revenue = $this->revenue($q());
        $peak = $q()->whereNotNull('placed_at')->pluck('placed_at')->countBy(fn ($at): int => (int) CarbonImmutable::parse($at)->tz(self::tz())->format('G'))->sortDesc()->keys()->first();
        $parts = ['Card' => 0, 'Cash' => 0, 'Online' => 0];
        foreach (OrderPayment::query()->whereIn('order_id', $q()->select('id'))->where('status', PaymentStatus::Paid)->selectRaw('method, sum(amount_minor) as t')->groupBy('method')->pluck('t', 'method') as $method => $t) {
            $parts[match ((string) $method) {
                'card' => 'Card', 'cash' => 'Cash', default => 'Online'
            }] += (int) $t;
        }
        $parts = array_filter($parts);

        return [
            'bills' => $bills, 'aov' => $bills > 0 ? intdiv($revenue, $bills) : 0, 'total' => array_sum($parts),
            'peak' => $peak === null ? null : CarbonImmutable::createFromTime((int) $peak)->format('ga'),
            'parts' => collect($parts)->mapWithKeys(fn (int $v, string $k): array => [__($k) => $v])->all(),
        ];
    }

    /** @return list<array{number: string, items: string, time: string, total: string, status: OrderStatus, channel: string, id: int}> */
    public function recentOrders(string $period): array
    {
        ['from' => $from, 'until' => $until] = self::window($period);

        return Order::query()->with('items')->whereIn('branch_id', $this->branchIds)->whereBetween('business_date', [$from->toDateString(), $until->toDateString()])
            ->latest('placed_at')->latest('id')->limit(8)->get()
            ->map(fn (Order $o): array => [
                'id' => $o->id,
                'number' => '#'.$o->number,
                'items' => $o->items->take(2)->map(fn (OrderItem $i): string => $i->quantity.'× '.$i->name)->implode(', ').($o->items->count() > 2 ? ' +'.($o->items->count() - 2) : ''),
                'time' => (string) ($o->placed_at ?? $o->created_at)?->tz(self::tz())->format('g:i A'),
                'total' => Money::format($o->total_minor),
                'status' => $o->status,
                'channel' => $o->channel->value === 'table_qr' ? __('QR') : match ($o->type) {
                    OrderType::DineIn => __('Dine-in'), OrderType::Delivery => __('Delivery'), default => __('Pickup')
                },
            ])->all();
    }

    /** @return list<array{name: string, role: string, orders: int}> Active staff with their role and orders handled today (no clock-in data is kept). */
    public function staff(): array
    {
        $today = Order::query()->whereIn('branch_id', $this->branchIds)->whereDate('business_date', now(self::tz())->toDateString())->whereNotNull('created_by_id')
            ->selectRaw('created_by_id, count(*) as n')->groupBy('created_by_id')->pluck('n', 'created_by_id');

        return Membership::query()->with('user.roles')->where('status', MembershipStatus::Active)->get()
            ->filter(fn (Membership $m): bool => $m->user !== null)
            ->map(fn (Membership $m): array => [
                'name' => (string) $m->user?->name,
                'role' => self::roleLabel((string) $m->user?->roles->first()?->getAttribute('name')),
                'orders' => (int) ($today[$m->user_id] ?? 0),
            ])->sortByDesc('orders')->take(6)->values()->all();
    }

    private static function roleLabel(string $role): string
    {
        return $role === '' ? __('Staff') : (TenantRole::tryFrom($role)?->label() ?? $role);
    }

    public static function delta(int|float $now, int|float|null $before): ?float
    {
        return PlatformOverview::delta($now, $before);
    }
}
