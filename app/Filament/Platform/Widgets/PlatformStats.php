<?php

declare(strict_types=1);

namespace App\Filament\Platform\Widgets;

use App\Filament\Platform\Concerns\HasPlatformPermission;
use App\Filament\Platform\Pages\Dashboard;
use App\Models\Tenant;
use App\Support\Money\Money;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Headline numbers for the chosen currency; money cards only for people who may see payments. */
class PlatformStats extends StatsOverviewWidget
{
    use HasPlatformPermission, InteractsWithPageFilters;

    protected static ?string $permission = 'widgets.platform_stats';

    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 'full';

    protected ?string $pollingInterval = null;

    protected function getStats(): array
    {
        ['currency' => $cur, 'metrics' => $m] = Dashboard::resolve($this->pageFilters);
        $money = fn (int $minor): string => (new Money($minor, $cur))->format();
        $counts = $m->counts();
        $finance = auth()->user()?->canPlatform('payments.view_any') ?? false;
        $failed = $m->openFailed();
        $mrr = $m->mrr()[$cur] ?? 0;
        $byGateway = $m->revenueByGateway(now()->startOfMonth()->toImmutable(), $cur);
        $gatewayText = $byGateway === [] ? __('No payments yet') : implode(' · ', array_map(fn (string $g, int $v): string => ucfirst($g === 'offline' ? __('manual') : $g).' '.$money($v), array_keys($byGateway), $byGateway));
        $trialsUrl = url('admin/tenants').'?'.http_build_query(['tableFilters' => ['trial_ending' => ['isActive' => true]]]);

        return array_values(array_filter([
            $finance ? Stat::make(__('MRR (:c)', ['c' => $cur]), $money($mrr))->description(__('Paying plans')) : null,
            $finance ? Stat::make(__('ARR (:c)', ['c' => $cur]), $money($mrr * 12))->description(__('MRR × 12')) : null,
            $finance ? Stat::make(__('ARPA (:c)', ['c' => $cur]), $money($m->arpa($cur)))->description(__('Average revenue per paying account')) : null,
            $finance ? Stat::make(__('Revenue this month'), $money(array_sum($byGateway)))->description($gatewayText) : null,
            $finance ? Stat::make(__('Open failed payments'), (string) $failed['count'])->description($failed['amount'] === [] ? __('None') : implode(' · ', array_map(fn (string $c, int $v): string => (new Money($v, $c))->format(), array_keys($failed['amount']), $failed['amount'])))
                ->color($failed['count'] > 0 ? 'danger' : null)->url(url('admin/subscriptions').'?'.http_build_query(['tableFilters' => ['status' => ['values' => ['past_due']]]])) : null,
            Stat::make(__('Restaurants without a plan'), (string) ($noPlan = Tenant::query()->whereDoesntHave('liveSubscription')->count()))->color($noPlan > 0 ? 'danger' : null)
                ->description(__('No trial and no subscription'))->url(url('admin/tenants').'?'.http_build_query(['tableFilters' => ['billing' => ['value' => 'none']]])),
            Stat::make(__('Trials ending in 7 days'), (string) $m->trialsEnding())->url($trialsUrl),
            Stat::make(__('Paying restaurants'), (string) $counts['active']),
            Stat::make(__('On trial'), (string) $counts['trialing']),
            Stat::make(__('Past due'), (string) $counts['past_due'])->color($counts['past_due'] > 0 ? 'danger' : null),
            Stat::make(__('Churn (30 days)'), $m->churn30().'%'),
            Stat::make(__('New restaurants (30 days)'), (string) $m->newRestaurants()),
        ]));
    }
}
