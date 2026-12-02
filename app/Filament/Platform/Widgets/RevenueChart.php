<?php

declare(strict_types=1);

namespace App\Filament\Platform\Widgets;

use App\Billing\Metrics;
use App\Filament\Platform\Concerns\HasPlatformPermission;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Filament\Widgets\ChartWidget;

/** Net subscription revenue per month for one currency (currencies are never mixed on one axis). */
class RevenueChart extends ChartWidget
{
    use HasPlatformPermission;

    protected static ?string $permission = 'widgets.revenue_chart';

    protected static ?int $sort = 2;

    protected ?string $maxHeight = '280px';

    public ?string $filter = 'USD';

    public function getHeading(): string
    {
        return __('Revenue by month');
    }

    protected function getFilters(): ?array
    {
        $codes = app(Metrics::class)->currencies();

        return array_combine($codes, $codes) ?: ['USD' => 'USD'];
    }

    protected function getData(): array
    {
        $currency = $this->filter ?: 'USD';
        $rows = app(Metrics::class)->revenueByMonth($currency);

        return [
            'datasets' => [[
                'label' => __('Revenue (:currency)', ['currency' => $currency]),
                'data' => array_map(fn (int $minor): float => (float) (new Money($minor, $currency))->toDecimal(), array_values($rows)),
                'borderWidth' => 2,
                'pointRadius' => 4,
                'tension' => 0.25,
            ]],
            'labels' => array_map(fn (string $m): string => CarbonImmutable::createFromFormat('Y-m', $m)->format('M y'), array_keys($rows)),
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
