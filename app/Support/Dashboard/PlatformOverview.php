<?php

declare(strict_types=1);

namespace App\Support\Dashboard;

use App\Billing\Metrics;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Numbers for the "Soft Coral" Platform dashboard. Everything comes from real subscriptions, payments and tenants
 * through Metrics (which already leaves out demo/test restaurants unless they are included). No history is
 * invented: where there is no previous value the delta is null and the card shows "—".
 */
final readonly class PlatformOverview
{
    public Metrics $metrics;

    public function __construct(public string $currency, public bool $demo)
    {
        $this->metrics = app(Metrics::class)->including($demo);
    }

    public function money(int $minor): string
    {
        return (new Money($minor, $this->currency))->format();
    }

    /** Short money for chart labels (A$1.2k). */
    public function short(float|int $minor): string
    {
        $v = $minor / 100;
        $sym = trim(str_replace(['0', '.', ',', ' '], '', (new Money(0, $this->currency))->format()));

        return $sym.($v >= 1000 ? round($v / 1000, 1).'k' : (string) round($v));
    }

    /** @return array{mrr: int, paying: int, trials: int, trialsEnding: int, churn: float, failed: int} */
    public function kpis(): array
    {
        $counts = $this->metrics->counts();

        return [
            'mrr' => $this->metrics->mrr()[$this->currency] ?? 0,
            // Paying = active/past-due subscriptions with a price above 0 (complimentary plans are A$0), demo/test left out unless included.
            'paying' => $this->metrics->paying(),
            'churn' => $this->metrics->churn30(),
            'failed' => $this->metrics->openFailed()['count'],
            'trials' => $counts['trialing'],
            'trialsEnding' => $this->metrics->trialsEnding(7),
        ];
    }

    /** @return array{labels: list<string>, values: list<int>, current: int, previous: int|null} */
    public function revenue(string $view): array
    {
        if ($view === 'yearly') {
            $from = now()->startOfYear()->subYears(4)->toImmutable();
            $rows = $this->metrics->payments()->whereIn('status', ['paid', 'partially_refunded', 'refunded'])->where('currency_code', $this->currency)->where('paid_at', '>=', $from)
                ->selectRaw('year(paid_at) as y, sum(amount_minor - refunded_minor) as net')->groupBy('y')->pluck('net', 'y');
            $labels = [];
            $values = [];
            for ($y = (int) $from->year; $y <= (int) now()->year; $y++) {
                $labels[] = (string) $y;
                $values[] = (int) ($rows[$y] ?? 0);
            }
        } else {
            $rows = $this->metrics->revenueByMonth($this->currency, 12);
            $labels = array_map(fn (string $m): string => (string) CarbonImmutable::createFromFormat('Y-m', $m)?->format('M'), array_keys($rows));
            $values = array_values($rows);
        }
        $n = count($values);

        return ['labels' => $labels, 'values' => $values, 'current' => $values[$n - 1] ?? 0, 'previous' => $n > 1 ? $values[$n - 2] : null];
    }

    /** @return array{parts: array<string, int>, total: int, invoices: int, arpa: int, failed: int} Revenue this year by gateway. */
    public function mix(): array
    {
        $from = now()->startOfYear()->toImmutable();
        $parts = [];
        foreach ($this->metrics->revenueByGateway($from, $this->currency) as $gateway => $net) {
            $label = match ($gateway) {
                'stripe' => 'Stripe', 'paypal' => 'PayPal', default => __('Manual'),
            };
            $parts[$label] = ($parts[$label] ?? 0) + max(0, $net);
        }
        arsort($parts);

        return [
            'parts' => $parts,
            'total' => array_sum($parts),
            'invoices' => $this->metrics->payments()->whereIn('status', ['paid', 'partially_refunded', 'refunded'])->where('paid_at', '>=', $from)->count(),
            'arpa' => $this->metrics->arpa($this->currency),
            'failed' => $this->metrics->openFailed()['count'],
        ];
    }

    /** @return list<array{name: string, count: int, share: int}> Live restaurants per plan and its share of MRR in this currency. */
    public function topPlans(): array
    {
        $rows = $this->metrics->subs()->join('plans', 'plans.id', '=', 'subscriptions.plan_id')
            ->whereIn('subscriptions.status', ['trialing', 'active', 'past_due'])->where('plans.type', '!=', 'complimentary')
            ->selectRaw("json_unquote(json_extract(plans.name, '$.en')) as plan, count(*) as n, sum(case when subscriptions.status in ('active','past_due') and subscriptions.currency_code = ? then (case subscriptions.`interval` when 'yearly' then subscriptions.amount_minor / 12 when 'lifetime' then 0 else subscriptions.amount_minor end) else 0 end) as mrr", [$this->currency])
            ->groupBy('plan')->orderByDesc('mrr')->orderByDesc('n')->limit(5)->toBase()->get();
        $total = max(1, (float) $rows->sum('mrr'));

        return $rows->map(fn (object $r): array => ['name' => (string) $r->plan, 'count' => (int) $r->n, 'share' => (int) round((float) $r->mrr / $total * 100)])->values()->all();
    }

    /** @return list<array<string, string>> Rows for the table card, by view. */
    /**
     * Rows for the table card, by view. Tenant-owned rows are read with withoutTenancy() and joined in PHP.
     *
     * @return list<array{a: string, b: string, c: string, d: string, status: string, url: string}>
     */
    public function table(string $view): array
    {
        $excluded = $this->metrics->excludedTenants();
        $rows = [];
        if ($view === 'signups') {
            $tenants = Tenant::query()->whereNotIn('id', $excluded)->latest()->limit(6)->get();
            $subs = Subscription::withoutTenancy()->with('plan')->whereIn('tenant_id', $tenants->modelKeys())->whereIn('status', ['trialing', 'active', 'past_due'])->get()->keyBy('tenant_id');
            foreach ($tenants as $t) {
                if (! $t instanceof Tenant) {
                    continue;
                }
                $sub = $subs->get($t->getKey());
                $rows[] = ['a' => $t->name, 'b' => $t->slug, 'c' => $sub instanceof Subscription ? (string) $sub->plan?->name : '—', 'd' => $t->created_at->diffForHumans(), 'status' => $sub instanceof Subscription ? $sub->status->value : 'none', 'url' => url('admin/tenants/'.$t->getRouteKey())];
            }

            return $rows;
        }
        if ($view === 'past_due') {
            foreach (Subscription::withoutTenancy()->with(['tenant', 'plan'])->where('status', 'past_due')->whereNotIn('tenant_id', $excluded)->latest('updated_at')->limit(6)->get() as $s) {
                $rows[] = ['a' => (string) $s->tenant?->name, 'b' => (string) $s->tenant?->slug, 'c' => (string) $s->plan?->name, 'd' => (new Money($s->amount_minor, $s->currency_code))->format(), 'status' => 'past_due', 'url' => url('admin/tenants/'.$s->tenant?->getRouteKey())];
            }

            return $rows;
        }
        $subIds = Subscription::withoutTenancy()->whereNotIn('tenant_id', $excluded)->pluck('id');
        $payments = SubscriptionPayment::withoutTenancy()->whereIn('subscription_id', $subIds)->latest('id')->limit(6)->get();
        $subs = Subscription::withoutTenancy()->with('tenant')->whereIn('id', $payments->pluck('subscription_id'))->get()->keyBy('id');
        foreach ($payments as $p) {
            $sub = $subs->get($p->subscription_id);
            $tenant = $sub instanceof Subscription ? $sub->tenant : null;
            $rows[] = ['a' => (string) $tenant?->name, 'b' => (string) $tenant?->slug, 'c' => ucfirst($p->gateway->value), 'd' => (new Money($p->amount_minor, $p->currency_code))->format(), 'status' => $p->status->value, 'url' => url('admin/payments')];
        }

        return $rows;
    }

    /** Live restaurants on complimentary plans (shown as one muted line under Top plans). */
    public function complimentary(): int
    {
        return $this->metrics->subs()->join('plans', 'plans.id', '=', 'subscriptions.plan_id')->whereIn('subscriptions.status', ['trialing', 'active', 'past_due'])->where('plans.type', 'complimentary')->count();
    }

    /** Short plan label for tight spaces: "Complimentary / Partner (all modules)" → "Comp / Partner". */
    public static function shortPlan(string $name): string
    {
        return trim((string) preg_replace(['/\s*\(.*?\)\s*/', '/\bComplimentary\b/i'], ['', 'Comp'], $name));
    }

    /** @return list<array{name: string, role: string, online: bool, seen: string}> Platform users by last activity. */
    public function team(): array
    {
        $active = DB::table('sessions')->whereNotNull('user_id')->selectRaw('user_id, max(last_activity) as t')->groupBy('user_id')->pluck('t', 'user_id');

        return User::query()->whereHas('platformRoles')->whereNull('deactivated_at')->get()
            ->map(fn (User $u): array => ['u' => $u, 't' => (int) ($active[$u->id] ?? 0) ?: (int) strtotime((string) $u->getRawOriginal('last_login_at'))])
            ->sortByDesc('t')->take(6)
            ->map(fn (array $r): array => [
                'name' => $r['u']->name,
                'role' => __(User::PLATFORM_ROLES[(string) $r['u']->platformRole()] ?? (string) $r['u']->platformRole()),
                'online' => $r['t'] >= now()->subMinutes(5)->getTimestamp(),
                'seen' => $r['t'] > 0 ? CarbonImmutable::createFromTimestamp($r['t'])->diffForHumans() : __('Never'),
            ])->values()->all();
    }

    public static function delta(int|float $now, int|float|null $before): ?float
    {
        if ($before === null || (float) $before === 0.0) {
            return null;
        }

        return round(($now - $before) / abs($before) * 100, 1);
    }
}
