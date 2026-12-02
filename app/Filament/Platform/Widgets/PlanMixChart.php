<?php

declare(strict_types=1);

namespace App\Filament\Platform\Widgets;

use App\Filament\Platform\Concerns\HasPlatformPermission;
use App\Filament\Platform\Pages\Dashboard;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;

/** Live subscriptions (trial, paying, past due) per plan, as bars so plans compare by length. */
class PlanMixChart extends ChartWidget
{
    use HasPlatformPermission, InteractsWithPageFilters;

    protected static ?string $permission = 'widgets.plan_mix_chart';

    protected static ?int $sort = 4;

    protected ?string $maxHeight = '280px';

    public function getHeading(): string
    {
        return __('Restaurants per plan');
    }

    protected function getData(): array
    {
        $rows = Dashboard::resolve($this->pageFilters)['metrics']->planMix();

        return [
            'datasets' => [['label' => __('Restaurants'), 'data' => array_values($rows), 'borderRadius' => 4, 'maxBarThickness' => 28]],
            'labels' => array_keys($rows),
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getOptions(): array
    {
        return ['indexAxis' => 'y', 'plugins' => ['legend' => ['display' => false]], 'scales' => ['x' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]]]];
    }
}
