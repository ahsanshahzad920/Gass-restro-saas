<?php

declare(strict_types=1);

namespace App\Billing;

use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Platform numbers for the dashboard and reports, straight from the billing tables. Amounts stay per
 * currency (no exchange rates). Demo and test restaurants are left out unless including(true).
 */
final class Metrics
{
    private const array LIVE = ['trialing', 'active', 'past_due'];

    private bool $includeDemo = false;

    /** @var list<int>|null */
    private ?array $excluded = null;

    public function including(bool $demo): self
    {
        $copy = clone $this;
        $copy->includeDemo = $demo;
        $copy->excluded = null;

        return $copy;
    }

    /** @return list<int> Demo and test restaurant ids (empty when demo data is included). */
    public function excludedTenants(): array
    {
        if ($this->includeDemo) {
            return [];
        }

        return $this->excluded ??= DB::table('tenants')->where(fn ($q) => $q->where('is_demo', true)->orWhere('is_test', true))->pluck('id')->map(fn ($v): int => (int) $v)->all();
    }

    /** @return Builder<Subscription> */
    public function subs(): Builder
    {
        return Subscription::withoutTenancy()->whereNotIn('subscriptions.tenant_id', $this->excludedTenants());
    }

    /** @return Builder<SubscriptionPayment> */
    public function payments(): Builder
    {
        return SubscriptionPayment::withoutTenancy()->whereNotIn('subscription_payments.tenant_id', $this->excludedTenants());
    }

    /** @return array<string, int> Monthly recurring revenue in minor units per currency (paying plans only). */
    public function mrr(): array
    {
        return $this->subs()->whereIn('status', ['active', 'past_due'])->where('amount_minor', '>', 0)
            ->selectRaw("currency_code, sum(case `interval` when 'yearly' then amount_minor / 12 when 'lifetime' then 0 else amount_minor end) as mrr")
            ->groupBy('currency_code')->pluck('mrr', 'currency_code')->map(fn ($v): int => (int) round((float) $v))->all();
    }

    public function paying(?string $currency = null): int
    {
        return $this->subs()->whereIn('status', ['active', 'past_due'])->where('amount_minor', '>', 0)->when($currency, fn ($q) => $q->where('currency_code', $currency))->count();
    }

    /** Average revenue per paying account, minor units. */
    public function arpa(string $currency): int
    {
        $n = $this->paying($currency);

        return $n === 0 ? 0 : (int) round(($this->mrr()[$currency] ?? 0) / $n);
    }

    /** @return array{trialing: int, active: int, past_due: int} */
    public function counts(): array
    {
        $rows = $this->subs()->whereIn('status', self::LIVE)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return ['trialing' => (int) ($rows['trialing'] ?? 0), 'active' => (int) ($rows['active'] ?? 0), 'past_due' => (int) ($rows['past_due'] ?? 0)];
    }

    public function trialsEnding(int $days = 7): int
    {
        return $this->subs()->where('status', 'trialing')->whereBetween('trial_ends_at', [now(), now()->addDays($days)])->count();
    }

    /** @return array{count: int, amount: array<string, int>} Failed payments of subscriptions that are still past due. */
    public function openFailed(): array
    {
        $pastDue = $this->subs()->where('status', 'past_due')->pluck('id')->all();
        $rows = $this->payments()->where('status', 'failed')->whereIn('subscription_id', $pastDue)
            ->selectRaw('currency_code, count(*) as n, sum(amount_minor) as total')->groupBy('currency_code')->toBase()->get();

        return ['count' => (int) $rows->sum('n'), 'amount' => $rows->mapWithKeys(fn (object $r): array => [(string) $r->currency_code => (int) $r->total])->all()];
    }

    /** Share of paying subscriptions that ended in the last 30 days, as a percentage with one decimal. */
    public function churn30(): float
    {
        $ended = $this->subs()->whereIn('status', ['canceled', 'expired'])->where('amount_minor', '>', 0)
            ->whereNotNull('current_period_starts_at')->where('ended_at', '>=', now()->subDays(30))->count();
        $base = $this->subs()->whereIn('status', ['active', 'past_due'])->count() + $ended;

        return $base === 0 ? 0.0 : round($ended / $base * 100, 1);
    }

    public function newRestaurants(int $days = 30): int
    {
        return DB::table('tenants')->whereNull('deleted_at')->whereNotIn('id', $this->excludedTenants())->where('created_at', '>=', now()->subDays($days))->count();
    }

    /** @return array<string, int> Net revenue (paid minus refunded) per currency since $from. */
    public function revenueSince(CarbonImmutable $from): array
    {
        return $this->payments()->whereIn('status', ['paid', 'partially_refunded', 'refunded'])->where('paid_at', '>=', $from)
            ->selectRaw('currency_code, sum(amount_minor - refunded_minor) as net')->groupBy('currency_code')
            ->pluck('net', 'currency_code')->map(fn ($v): int => (int) $v)->all();
    }

    /** @return array<string, int> Gateway => net revenue in one currency since $from. */
    public function revenueByGateway(CarbonImmutable $from, string $currency): array
    {
        return $this->payments()->whereIn('status', ['paid', 'partially_refunded', 'refunded'])->where('paid_at', '>=', $from)->where('currency_code', $currency)
            ->selectRaw('gateway, sum(amount_minor - refunded_minor) as net')->groupBy('gateway')
            ->pluck('net', 'gateway')->map(fn ($v): int => (int) $v)->all();
    }

    /** @return array<string, int> Month (Y-m) => net revenue in minor units for one currency. */
    public function revenueByMonth(string $currency, int $months = 12, ?CarbonImmutable $from = null): array
    {
        $from ??= now()->startOfMonth()->subMonths($months - 1)->toImmutable();
        $rows = $this->payments()->whereIn('status', ['paid', 'partially_refunded', 'refunded'])
            ->where('currency_code', $currency)->where('paid_at', '>=', $from)
            ->selectRaw("date_format(paid_at, '%Y-%m') as m, sum(amount_minor - refunded_minor) as net")->groupBy('m')->pluck('net', 'm');

        return $this->months($from, $months, fn (string $m): int => (int) ($rows[$m] ?? 0));
    }

    /** @return array<string, int> Month (Y-m) => restaurants created. */
    public function signupsByMonth(int $months = 12, ?CarbonImmutable $from = null): array
    {
        $from ??= now()->startOfMonth()->subMonths($months - 1)->toImmutable();
        $rows = DB::table('tenants')->whereNull('deleted_at')->whereNotIn('id', $this->excludedTenants())->where('created_at', '>=', $from)
            ->selectRaw("date_format(created_at, '%Y-%m') as m, count(*) as n")->groupBy('m')->pluck('n', 'm');

        return $this->months($from, $months, fn (string $m): int => (int) ($rows[$m] ?? 0));
    }

    /** @return array<string, int> Month (Y-m) => paying restaurants that ended. */
    public function churnByMonth(int $months = 12): array
    {
        $from = now()->startOfMonth()->subMonths($months - 1)->toImmutable();
        $rows = $this->subs()->whereIn('status', ['canceled', 'expired'])->where('amount_minor', '>', 0)->whereNotNull('current_period_starts_at')
            ->where('ended_at', '>=', $from)
            ->selectRaw("date_format(ended_at, '%Y-%m') as m, count(*) as n")->groupBy('m')->pluck('n', 'm');

        return $this->months($from, $months, fn (string $m): int => (int) ($rows[$m] ?? 0));
    }

    /** @return array<string, int> Plan name => live subscriptions. */
    public function planMix(): array
    {
        return $this->subs()->join('plans', 'plans.id', '=', 'subscriptions.plan_id')
            ->whereIn('subscriptions.status', self::LIVE)
            ->selectRaw("json_unquote(json_extract(plans.name, '$.en')) as plan, count(*) as n")
            ->groupBy('plan', 'plans.sort')->orderBy('plans.sort')->pluck('n', 'plan')->map(fn ($v): int => (int) $v)->all();
    }

    /** @return list<string> */
    public function currencies(): array
    {
        return DB::table('plan_prices')->where('is_active', true)->distinct()->orderBy('currency_code')->pluck('currency_code')->all();
    }

    /** Number of whole months between two dates (inclusive), at least 1. */
    public static function monthsBetween(CarbonImmutable $from, CarbonImmutable $until): int
    {
        return max(1, (int) $from->startOfMonth()->diffInMonths($until->startOfMonth()) + 1);
    }

    /**
     * @param  callable(string): int  $value
     * @return array<string, int>
     */
    private function months(CarbonImmutable $from, int $months, callable $value): array
    {
        $out = [];
        $start = $from->startOfMonth();
        for ($i = 0; $i < $months; $i++) {
            $m = $start->addMonths($i)->format('Y-m');
            $out[$m] = $value($m);
        }

        return $out;
    }
}
