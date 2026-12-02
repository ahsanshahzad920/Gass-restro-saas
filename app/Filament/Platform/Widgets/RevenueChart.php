<?php

declare(strict_types=1);

namespace App\Filament\Platform\Widgets;

use App\Filament\Platform\Concerns\HasPlatformPermission;
use App\Filament\Platform\Pages\Dashboard;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;

/** Net subscription revenue per month in the dashboard currency (currencies are never mixed on one axis). */
class RevenueChart extends ChartWidget
{
    use HasPlatformPermission, InteractsWithPageFilters;

    protected static ?string $permission = 'widgets.revenue_chart';

    protected static ?int $sort = 2;

    protected ?string $maxHeight = '280px';

    public function getHeading(): string
    {
        return __('Revenue by month (:c)', ['c' => Dashboard::resolve($this->pageFilters)['currency']]);
    }

    protected function getData(): array
    {
        ['from' => $from, 'months' => $months, 'currency' => $currency, 'metrics' => $m] = Dashboard::resolve($this->pageFilters);
        $rows = $m->revenueByMonth($currency, $months, $from);

        return [
            'datasets' => [[
                'label' => __('Revenue (:currency)', ['currency' => $currency]),
                'data' => array_map(fn (int $minor): float => (float) (new Money($minor, $currency))->toDecimal(), array_values($rows)),
                'borderWidth' => 2, 'pointRadius' => 4, 'tension' => 0.25,
            ]],
            'labels' => array_map(fn (string $mo): string => CarbonImmutable::createFromFormat('Y-m', $mo)->format('M y'), array_keys($rows)),
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }

    protected function getOptions(): array
    {
        return ['plugins' => ['legend' => ['display' => false]], 'scales' => ['y' => ['beginAtZero' => true]]];
    }
}
