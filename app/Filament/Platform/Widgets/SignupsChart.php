<?php

declare(strict_types=1);

namespace App\Filament\Platform\Widgets;

use App\Billing\Metrics;
use Carbon\CarbonImmutable;
use Filament\Widgets\ChartWidget;

/** New restaurants per month. */
class SignupsChart extends ChartWidget
{
    protected static ?int $sort = 3;

    protected ?string $maxHeight = '280px';

    public static function canView(): bool
    {
        return auth()->user()?->canPlatform('dashboard') ?? false;
    }

    public function getHeading(): string
    {
        return __('New restaurants by month');
    }

    protected function getData(): array
    {
        $rows = app(Metrics::class)->signupsByMonth();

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
