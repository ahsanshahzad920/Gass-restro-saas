<?php

declare(strict_types=1);

namespace App\Filament\Platform\Pages;

use App\Billing\Reports as ReportData;
use App\Filament\Platform\Concerns\HasPlatformPermission;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/**
 * Platform reports in tabs: monthly overview, MRR movement, cohorts, trial → paid, revenue breakdown,
 * LTV/ARPA and failed-payment recovery. Date range, currency and "include demo data" apply to every tab;
 * each tab exports its table as CSV.
 */
class Reports extends Page
{
    use HasPlatformPermission;

    protected static ?string $permission = 'reports.view';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-chart-column';

    protected static string|UnitEnum|null $navigationGroup = 'Reports';

    protected static ?int $navigationSort = 10;

    protected static ?string $slug = 'reports';

    protected string $view = 'filament.platform.reports';

    public const array TABS = [
        'monthly' => 'Monthly overview', 'mrrMovement' => 'MRR movement', 'cohorts' => 'Churn & retention', 'conversion' => 'Trial → paid',
        'revenueBreakdown' => 'Revenue by plan / gateway / country', 'ltv' => 'LTV & ARPA', 'recovery' => 'Failed payment recovery',
    ];

    public string $tab = 'monthly';

    public string $from = '';

    public string $until = '';

    public string $currency = 'AUD';

    public bool $demo = false;

    public static function getNavigationLabel(): string
    {
        return __('Revenue & growth');
    }

    public function getTitle(): string
    {
        return __('Revenue & growth');
    }

    public function mount(): void
    {
        $this->from = now()->startOfMonth()->subMonths(11)->toDateString();
        $this->until = now()->toDateString();
    }

    /** @return array{columns: list<string>, rows: list<list<string|int>>, note: ?string} */
    public function report(): array
    {
        $tab = array_key_exists($this->tab, self::TABS) ? $this->tab : 'monthly';
        $from = CarbonImmutable::parse($this->from ?: now()->subYear()->toDateString())->startOfDay();
        $until = CarbonImmutable::parse($this->until ?: now()->toDateString())->endOfDay();

        return (new ReportData($from, $until, in_array($this->currency, ['AUD', 'USD'], true) ? $this->currency : 'AUD', $this->demo))->{$tab}();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('csv')->label(__('Export this table (CSV)'))->icon('lucide-download')
                ->authorize(fn (): bool => auth()->user()?->canPlatform('reports.export') ?? false)
                ->action(function (): StreamedResponse {
                    $r = $this->report();
                    activity('platform')->causedBy(auth()->user())->event('report.exported')->withProperties(['tab' => $this->tab, 'currency' => $this->currency])->log('Exported report '.$this->tab);

                    return response()->streamDownload(function () use ($r): void {
                        $out = fopen('php://output', 'w');
                        fputcsv($out, $r['columns']);
                        foreach ($r['rows'] as $row) {
                            fputcsv($out, $row);
                        }
                        fclose($out);
                    }, 'report-'.$this->tab.'-'.$this->currency.'-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv']);
                }),
        ];
    }
}
