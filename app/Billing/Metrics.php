<?php

declare(strict_types=1);

namespace App\Billing;

use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Platform numbers for the dashboard and reports, straight from the billing tables. Amounts are kept
 * per currency (no exchange rates): USD and AUD are never added together.
 */
final class Metrics
{
    private const array LIVE = ['trialing', 'active', 'past_due'];

    /** @return array<string, int> Monthly recurring revenue in minor units per currency (paid plans only, trials excluded). */
    public function mrr(): array
    {
        return Subscription::withoutTenancy()
            ->whereIn('status', ['active', 'past_due'])
            ->where('amount_minor', '>', 0)
            ->selectRaw("currency_code, sum(case `interval` when 'yearly' then amount_minor / 12 when 'lifetime' then 0 else amount_minor end) as mrr")
            ->groupBy('currency_code')
            ->pluck('mrr', 'currency_code')
            ->map(fn ($v): int => (int) round((float) $v))
            ->all();
    }

    /** @return array{trialing: int, active: int, past_due: int} */
    public function counts(): array
    {
        $rows = Subscription::withoutTenancy()->whereIn('status', self::LIVE)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return ['trialing' => (int) ($rows['trialing'] ?? 0), 'active' => (int) ($rows['active'] ?? 0), 'past_due' => (int) ($rows['past_due'] ?? 0)];
    }

    /** Share of paying subscriptions that ended in the last 30 days, as a percentage with one decimal. */
    public function churn30(): float
    {
        $ended = Subscription::withoutTenancy()->whereIn('status', ['canceled', 'expired'])->where('amount_minor', '>', 0)
            ->whereNotNull('current_period_starts_at')->where('ended_at', '>=', now()->subDays(30))->count();
        $base = Subscription::withoutTenancy()->whereIn('status', ['active', 'past_due'])->count() + $ended;

        return $base === 0 ? 0.0 : round($ended / $base * 100, 1);
    }

    public function newRestaurants(int $days = 30): int
    {
        return DB::table('tenants')->whereNull('deleted_at')->where('created_at', '>=', now()->subDays($days))->count();
    }

    /** @return array<string, int> Net revenue (paid minus refunded) in minor units per currency since $from. */
    public function revenueSince(CarbonImmutable $from): array
    {
        return SubscriptionPayment::withoutTenancy()->whereIn('status', ['paid', 'partially_refunded', 'refunded'])->where('paid_at', '>=', $from)
            ->selectRaw('currency_code, sum(amount_minor - refunded_minor) as net')->groupBy('currency_code')
            ->pluck('net', 'currency_code')->map(fn ($v): int => (int) $v)->all();
    }

    /** @return array<string, int> Month (Y-m) => net revenue in minor units, last $months months, one currency. */
    public function revenueByMonth(string $currency, int $months = 12): array
    {
        $from = now()->startOfMonth()->subMonths($months - 1)->toImmutable();
        $rows = SubscriptionPayment::withoutTenancy()->whereIn('status', ['paid', 'partially_refunded', 'refunded'])
            ->where('currency_code', $currency)->where('paid_at', '>=', $from)
            ->selectRaw("date_format(paid_at, '%Y-%m') as m, sum(amount_minor - refunded_minor) as net")->groupBy('m')->pluck('net', 'm');

        return $this->months($from, $months, fn (string $m): int => (int) ($rows[$m] ?? 0));
    }

    /** @return array<string, int> Month (Y-m) => restaurants created. */
    public function signupsByMonth(int $months = 12): array
    {
        $from = now()->startOfMonth()->subMonths($months - 1)->toImmutable();
        $rows = DB::table('tenants')->whereNull('deleted_at')->where('created_at', '>=', $from)
            ->selectRaw("date_format(created_at, '%Y-%m') as m, count(*) as n")->groupBy('m')->pluck('n', 'm');

        return $this->months($from, $months, fn (string $m): int => (int) ($rows[$m] ?? 0));
    }

    /** @return array<string, int> Month (Y-m) => paying subscriptions that ended. */
    public function churnByMonth(int $months = 12): array
    {
        $from = now()->startOfMonth()->subMonths($months - 1)->toImmutable();
        $rows = Subscription::withoutTenancy()->whereIn('status', ['canceled', 'expired'])->where('amount_minor', '>', 0)->whereNotNull('current_period_starts_at')
            ->where('ended_at', '>=', $from)
            ->selectRaw("date_format(ended_at, '%Y-%m') as m, count(*) as n")->groupBy('m')->pluck('n', 'm');

        return $this->months($from, $months, fn (string $m): int => (int) ($rows[$m] ?? 0));
    }

    /** @return array<string, int> Plan name => live subscriptions. */
    public function planMix(): array
    {
        return Subscription::withoutTenancy()->join('plans', 'plans.id', '=', 'subscriptions.plan_id')
            ->whereIn('subscriptions.status', self::LIVE)->where('plans.is_active', true)
            ->selectRaw("json_unquote(json_extract(plans.name, '$.en')) as plan, count(*) as n")
            ->groupBy('plan', 'plans.sort')->orderBy('plans.sort')->pluck('n', 'plan')->map(fn ($v): int => (int) $v)->all();
    }

    /** @return list<string> */
    public function currencies(): array
    {
        return DB::table('plan_prices')->where('is_active', true)->distinct()->orderBy('currency_code')->pluck('currency_code')->all();
    }

    /**
     * @param  callable(string): int  $value
     * @return array<string, int>
     */
    private function months(CarbonImmutable $from, int $months, callable $value): array
    {
        $out = [];
        for ($i = 0; $i < $months; $i++) {
            $m = $from->addMonths($i)->format('Y-m');
            $out[$m] = $value($m);
        }

        return $out;
    }
}
