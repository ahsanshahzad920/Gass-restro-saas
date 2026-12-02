<?php

declare(strict_types=1);

namespace App\Filament\Platform\Widgets;

use App\Billing\Metrics;
use App\Filament\Platform\Concerns\HasPlatformPermission;
use App\Support\Money\Money;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Headline numbers: MRR per currency, paying and trialling restaurants, past due, churn, new restaurants, revenue this month. */
class PlatformStats extends StatsOverviewWidget
{
    use HasPlatformPermission;

    protected static ?string $permission = 'widgets.platform_stats';

    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 'full';

    protected ?string $pollingInterval = null;

    protected function getStats(): array
    {
        $m = app(Metrics::class);
        $money = fn (array $byCurrency): string => $byCurrency === [] ? '0' : implode(' · ', array_map(fn (string $c, int $v): string => (new Money($v, $c))->format(), array_keys($byCurrency), $byCurrency));
        $counts = $m->counts();
        $finance = auth()->user()?->canPlatform('payments.view_any') ?? false;

        return array_values(array_filter([
            $finance ? Stat::make(__('Monthly recurring revenue'), $money($m->mrr()))->description(__('Paying plans, per currency')) : null,
            $finance ? Stat::make(__('Revenue this month'), $money($m->revenueSince(now()->startOfMonth()->toImmutable())))->description(__('After refunds')) : null,
            Stat::make(__('Paying restaurants'), (string) $counts['active']),
            Stat::make(__('On trial'), (string) $counts['trialing']),
            Stat::make(__('Past due'), (string) $counts['past_due'])->color($counts['past_due'] > 0 ? 'danger' : null),
            Stat::make(__('Churn (30 days)'), $m->churn30().'%'),
            Stat::make(__('New restaurants (30 days)'), (string) $m->newRestaurants()),
        ]));
    }
}
