<?php

declare(strict_types=1);

namespace App\Filament\Platform\Widgets;

use App\Filament\Platform\Concerns\HasPlatformPermission;
use App\Filament\Platform\Pages\Dashboard;
use Carbon\CarbonImmutable;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;

/** New restaurants per month. */
class SignupsChart extends ChartWidget
{
    use HasPlatformPermission, InteractsWithPageFilters;

    protected static ?string $permission = 'widgets.signups_chart';

    protected static ?int $sort = 3;

    protected ?string $maxHeight = '280px';

    public function getHeading(): string
    {
        return __('New restaurants by month');
    }

    protected function getData(): array
    {
        ['from' => $from, 'months' => $months, 'metrics' => $m] = Dashboard::resolve($this->pageFilters);
        $rows = $m->signupsByMonth($months, $from);

        return [
            'datasets' => [['label' => __('New restaurants'), 'data' => array_values($rows), 'borderRadius' => 4, 'maxBarThickness' => 28]],
            'labels' => array_map(fn (string $m): string => CarbonImmutable::createFromFormat('Y-m', $m)->format('M y'), array_keys($rows)),
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getOptions(): array
    {
        return ['plugins' => ['legend' => ['display' => false]], 'scales' => ['y' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]]]];
    }
}
