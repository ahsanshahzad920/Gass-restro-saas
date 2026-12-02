<?php

declare(strict_types=1);

namespace App\Billing;

use App\Enums\BillingInterval;
use App\Models\Activity;
use App\Models\PlanPrice;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\Tenant;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Platform reports, one currency at a time, demo and test restaurants left out unless included.
 * Each method returns ['columns' => [...], 'rows' => [[...], ...], 'note' => ?string] ready for a table and CSV.
 */
final class Reports
{
    private Metrics $m;

    /** @var Collection<int, Subscription>|null */
    private ?Collection $subs = null;

    public function __construct(private CarbonImmutable $from, private CarbonImmutable $until, private string $currency, bool $includeDemo)
    {
        $this->m = app(Metrics::class)->including($includeDemo);
    }

    /** @return list<CarbonImmutable> First day of every month in the range. */
    private function months(): array
    {
        $out = [];
        for ($d = $this->from->startOfMonth(); $d->lte($this->until); $d = $d->addMonthNoOverflow()) {
            $out[] = $d;
        }

        return $out;
    }

    /** @return Collection<int, Subscription> Paying subscriptions in the currency (amount > 0). */
    private function paying(): Collection
    {
        return $this->subs ??= $this->m->subs()->with('planPrice')->where('currency_code', $this->currency)->where('amount_minor', '>', 0)->get();
    }

    private function monthlyAmount(Subscription $s): int
    {
        return (int) round($s->interval === BillingInterval::Yearly ? $s->amount_minor / 12 : ($s->interval === BillingInterval::Lifetime ? 0 : $s->amount_minor));
    }

    private function fmt(int $minor): string
    {
        return (new Money($minor, $this->currency))->format();
    }

    private function liveAt(Subscription $s, CarbonImmutable $at): bool
    {
        $start = $s->current_period_starts_at !== null && $s->trial_ends_at !== null ? $s->trial_ends_at : ($s->created_at ?? $at);

        return $start->lte($at) && ($s->ended_at === null || $s->ended_at->gt($at)) && in_array($s->status->value, ['active', 'past_due', 'canceled', 'expired'], true);
    }

    /** @return array{columns: list<string>, rows: list<list<string|int>>, note: ?string} */
    public function mrrMovement(): array
    {
        $rows = [];
        $swaps = Activity::query()->where('event', 'subscription.swapped')->whereBetween('created_at', [$this->from, $this->until])->get();
        foreach ($this->months() as $month) {
            $end = $month->endOfMonth();
            $new = $react = $churn = $exp = $con = 0;
            foreach ($this->paying() as $s) {
                $paidStart = $s->trial_ends_at ?? $s->created_at;
                if ($paidStart !== null && $paidStart->between($month, $end) && $this->liveAt($s, $end)) {
                    $earlier = $this->paying()->first(fn (Subscription $o): bool => $o->tenant_id === $s->tenant_id && $o->id !== $s->id && $o->ended_at !== null && $o->ended_at->lt($month));
                    $earlier ? $react += $this->monthlyAmount($s) : $new += $this->monthlyAmount($s);
                }
                if ($s->ended_at !== null && $s->ended_at->between($month, $end)) {
                    $churn += $this->monthlyAmount($s);
                }
            }
            foreach ($swaps->filter(fn (Activity $a): bool => $a->created_at !== null && $a->created_at->between($month, $end)) as $a) {
                $p = $a->properties?->toArray() ?? [];
                $old = isset($p['from']) ? PlanPrice::query()->find($p['from']) : null;
                $newP = isset($p['to']) ? PlanPrice::query()->find($p['to']) : null;
                if ($old?->currency_code === $this->currency && $newP !== null) {
                    $d = (int) round(SubscriptionService::monthly($newP) - SubscriptionService::monthly($old));
                    $d > 0 ? $exp += $d : $con -= $d;
                }
            }
            $mrr = $this->paying()->filter(fn (Subscription $s): bool => $this->liveAt($s, $end))->sum(fn (Subscription $s): int => $this->monthlyAmount($s));
            $rows[] = [$month->format('M Y'), $this->fmt($new), $this->fmt($exp), '−'.$this->fmt($con), '−'.$this->fmt($churn), $this->fmt($react), $this->fmt($new + $exp + $react - $con - $churn), $this->fmt((int) $mrr)];
        }

        return ['columns' => [__('Month'), __('New'), __('Expansion'), __('Contraction'), __('Churn'), __('Reactivation'), __('Net movement'), __('MRR at month end')], 'rows' => $rows, 'note' => null];
    }

    /** @return array{columns: list<string>, rows: list<list<string|int>>, note: ?string} */
    public function cohorts(): array
    {
        $months = array_slice($this->months(), -12);
        $tenants = Tenant::query()->whereNotIn('id', $this->m->excludedTenants())->whereBetween('created_at', [$months[0] ?? $this->from, $this->until])->get(['id', 'created_at']);
        $subs = $this->m->subs()->where('amount_minor', '>', 0)->get();
        $rows = [];
        foreach ($months as $cohort) {
            $ids = $tenants->filter(fn ($t): bool => $t instanceof Tenant && CarbonImmutable::parse($t->created_at)->isSameMonth($cohort))->pluck('id')->all();
            $row = [$cohort->format('M Y'), count($ids)];
            for ($k = 0; $k < 12; $k++) {
                $at = $cohort->addMonthsNoOverflow($k)->endOfMonth();
                if ($at->gt(now()->endOfMonth())) {
                    $row[] = '';

                    continue;
                }
                $kept = $ids === [] ? 0 : $subs->filter(fn (Subscription $s): bool => in_array($s->tenant_id, $ids, true) && $this->liveAt($s, $at))->pluck('tenant_id')->unique()->count();
                $row[] = $ids === [] ? '—' : round($kept / count($ids) * 100).'%';
            }
            $rows[] = $row;
        }

        return ['columns' => [__('Signed up'), __('Restaurants'), ...array_map(fn (int $k): string => 'M'.$k, range(0, 11))], 'rows' => $rows, 'note' => __('Share of each sign-up month that had a paying plan k months later (all currencies).')];
    }

    /** @return array{columns: list<string>, rows: list<list<string|int>>, note: ?string} */
    public function conversion(): array
    {
        $trials = $this->m->subs()->with(['plan', 'tenant'])->whereNotNull('trial_ends_at')->whereBetween('created_at', [$this->from, $this->until])->get();
        $paidTenants = $this->m->payments()->where('status', 'paid')->distinct()->pluck('tenant_id')->flip();
        $rows = [];
        foreach (['month' => fn (Subscription $s): string => $s->created_at?->format('Y-m') ?? '?', 'plan' => fn (Subscription $s): string => (string) $s->plan?->name, 'country' => fn (Subscription $s): string => (string) ($s->tenant->country_code ?? '—')] as $by => $key) {
            foreach ($trials->groupBy($key)->sortKeys() as $group => $items) {
                $converted = $items->filter(fn (Subscription $s): bool => isset($paidTenants[$s->tenant_id]))->count();
                $rows[] = [__(ucfirst($by)), (string) $group, $items->count(), $converted, $items->count() ? round($converted / $items->count() * 100).'%' : '—'];
            }
        }

        return ['columns' => [__('By'), __('Group'), __('Trials started'), __('Became paying'), __('Conversion')], 'rows' => $rows, 'note' => null];
    }

    /** @return array{columns: list<string>, rows: list<list<string|int>>, note: ?string} */
    public function revenueBreakdown(): array
    {
        $payments = $this->m->payments()->with(['subscription' => fn ($q) => $q->withoutGlobalScopes(), 'subscription.plan', 'subscription.tenant'])
            ->where('currency_code', $this->currency)->whereIn('status', ['paid', 'partially_refunded', 'refunded'])->whereBetween('paid_at', [$this->from, $this->until])->get();
        $total = max(1, (int) $payments->sum(fn (SubscriptionPayment $p): int => $p->amount_minor - $p->refunded_minor));
        $rows = [];
        foreach (['Plan' => fn (SubscriptionPayment $p): string => (string) $p->subscription?->plan?->name, 'Gateway' => fn (SubscriptionPayment $p): string => $p->gateway->name, 'Country' => fn (SubscriptionPayment $p): string => (string) ($p->subscription->tenant->country_code ?? '—')] as $by => $key) {
            foreach ($payments->groupBy($key)->sortKeys() as $group => $items) {
                $net = (int) $items->sum(fn (SubscriptionPayment $p): int => $p->amount_minor - $p->refunded_minor);
                $rows[] = [__($by), (string) $group, $items->count(), $this->fmt($net), round($net / $total * 100, 1).'%'];
            }
        }

        return ['columns' => [__('By'), __('Group'), __('Payments'), __('Net revenue'), __('Share')], 'rows' => $rows, 'note' => null];
    }

    /** @return array{columns: list<string>, rows: list<list<string|int>>, note: ?string} */
    public function ltv(): array
    {
        $rows = [];
        foreach ($this->months() as $month) {
            $end = $month->endOfMonth();
            $live = $this->paying()->filter(fn (Subscription $s): bool => $this->liveAt($s, $end));
            $startLive = $this->paying()->filter(fn (Subscription $s): bool => $this->liveAt($s, $month->subSecond()))->count();
            $churned = $this->paying()->filter(fn (Subscription $s): bool => $s->ended_at !== null && $s->ended_at->between($month, $end))->count();
            $mrr = (int) $live->sum(fn (Subscription $s): int => $this->monthlyAmount($s));
            $arpa = $live->count() ? (int) round($mrr / $live->count()) : 0;
            $churnRate = $startLive ? $churned / $startLive : 0;
            $rows[] = [$month->format('M Y'), $live->count(), $this->fmt($arpa), round($churnRate * 100, 1).'%', $churnRate > 0 ? $this->fmt((int) round($arpa / $churnRate)) : __('n/a (no churn)')];
        }

        return ['columns' => [__('Month'), __('Paying'), 'ARPA', __('Monthly churn'), 'LTV (ARPA ÷ churn)'], 'rows' => $rows, 'note' => __('LTV is only meaningful once a few months have churn.')];
    }

    /** @return array{columns: list<string>, rows: list<list<string|int>>, note: ?string} */
    public function recovery(): array
    {
        $failed = $this->m->payments()->where('status', 'failed')->where('currency_code', $this->currency)->whereBetween('created_at', [$this->from, $this->until])->get();
        $rows = [];
        foreach ($failed->groupBy(fn (SubscriptionPayment $p): string => $p->created_at?->format('Y-m') ?? '?')->sortKeys() as $m => $items) {
            $recovered = $items->filter(fn (SubscriptionPayment $p): bool => SubscriptionPayment::withoutTenancy()->where('subscription_id', $p->subscription_id)->where('status', 'paid')
                ->whereBetween('paid_at', [$p->created_at, $p->created_at?->addDays(14)])->exists())->count();
            $rows[] = [CarbonImmutable::createFromFormat('Y-m', $m)?->format('M Y') ?? $m, $items->count(), $recovered, round($recovered / max(1, $items->count()) * 100).'%', $this->fmt((int) $items->sum('amount_minor'))];
        }

        return ['columns' => [__('Month'), __('Failed payments'), __('Recovered within 14 days'), __('Recovery rate'), __('Amount at risk')], 'rows' => $rows, 'note' => $rows === [] ? __('No failed payments in this period.') : null];
    }

    /** @return array{columns: list<string>, rows: list<list<string|int>>, note: ?string} Monthly revenue with months over twice the median flagged. */
    public function monthly(): array
    {
        $byMonth = $this->m->revenueByMonth($this->currency, count($this->months()), $this->from->startOfMonth());
        $nonZero = array_values(array_filter($byMonth));
        sort($nonZero);
        $median = $nonZero === [] ? 0 : $nonZero[intdiv(count($nonZero), 2)];
        $signups = $this->m->signupsByMonth(count($this->months()), $this->from->startOfMonth());
        $churn = $this->m->churnByMonth(count($this->months()));
        $yearly = $this->m->payments()->where('currency_code', $this->currency)->where('status', '!=', 'failed')->whereIn('subscription_id', $this->m->subs()->where('interval', 'yearly')->pluck('id'))
            ->whereBetween('paid_at', [$this->from, $this->until])->get()->groupBy(fn (SubscriptionPayment $p): string => (string) $p->paid_at?->format('Y-m'));
        $rows = [];
        foreach ($byMonth as $m => $minor) {
            $flag = $median > 0 && $minor > 2 * $median ? '⚑ '.__('includes :n yearly payment(s)', ['n' => count($yearly[$m] ?? [])]) : '';
            $rows[] = [CarbonImmutable::createFromFormat('Y-m', $m)?->format('M Y') ?? $m, $this->fmt($minor), $signups[$m] ?? 0, $churn[$m] ?? 0, $flag];
        }

        return ['columns' => [__('Month'), __('Net revenue'), __('New restaurants'), __('Paying lost'), __('Note')], 'rows' => array_reverse($rows), 'note' => __('⚑ marks months above twice the median, usually because yearly plans are paid up front.')];
    }
}
