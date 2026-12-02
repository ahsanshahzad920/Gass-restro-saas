<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Reports;

use App\Filament\Restaurant\Concerns\Money;
use App\Filament\Restaurant\RestaurantResource;
use App\Jobs\RunDataExport;
use App\Models\Branch;
use App\Support\Branches\BusinessDay;
use App\Support\Reports\Catalog;
use App\Support\Reports\Report;
use App\Support\Reports\ReportFilters;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Livewire\Attributes\Url;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/**
 * One page per report group (Sales, POS, Gift cards, Inventory, Loyalty, Reservations).
 * Pick a report, a branch and business days; export CSV or XLSX with formula protection.
 */
abstract class ReportGroupPage extends Page
{
    protected static string|UnitEnum|null $navigationGroup = 'Finance';

    protected string $view = 'filament.restaurant.report';

    #[Url]
    public ?string $report = null;

    #[Url]
    public ?int $branch = null;

    #[Url]
    public ?string $from = null;

    #[Url]
    public ?string $until = null;

    abstract public static function group(): string;

    public static function getNavigationIcon(): string|BackedEnum|null
    {
        return Catalog::groups()[static::group()]['icon'];
    }

    public static function getNavigationLabel(): string
    {
        return Catalog::groups()[static::group()]['label'];
    }

    public function getTitle(): string
    {
        return __('Reports').' · '.static::getNavigationLabel();
    }

    public static function canAccess(): bool
    {
        return RestaurantResource::moduleOn('reports') && RestaurantResource::moduleOn(Catalog::groups()[static::group()]['module'])
            && (auth()->user()?->can('reports.view') ?? false);
    }

    public function mount(): void
    {
        $branch = Branch::query()->where('is_default', true)->first();
        $today = $branch !== null ? BusinessDay::of($branch) : CarbonImmutable::today();
        $this->until ??= $today->toDateString();
        $this->from ??= $today->subDays(29)->toDateString();
        $this->report = array_key_exists((string) $this->report, $this->reports()) ? $this->report : array_key_first($this->reports());
    }

    /** @return array<string, Report> */
    public function reports(): array
    {
        return array_filter(Catalog::group(static::group()), fn (Report $r): bool => RestaurantResource::moduleOn($r->module));
    }

    public function current(): Report
    {
        $reports = $this->reports();

        return $reports[$this->report] ?? ($reports === [] ? abort(404) : reset($reports));
    }

    public function filters(): ReportFilters
    {
        $from = CarbonImmutable::parse((string) $this->from);
        $until = CarbonImmutable::parse((string) $this->until);

        return new ReportFilters($from->min($until), $until->max($from), $this->branch ?: null);
    }

    /** @return array<string, array{0: string, 1: string}> */
    public function columns(): array
    {
        return $this->current()->columns;
    }

    /** @return list<array<string, mixed>> */
    public function rows(): array
    {
        return ($this->current()->rows)($this->filters());
    }

    /** @return array<string, mixed>|null */
    public function chart(): ?array
    {
        $chart = $this->current()->chart;

        $data = $chart === null ? null : $chart($this->rows());

        return $data === null ? null : $data + ['title' => $this->current()->title];
    }

    /** @return array<int, string> */
    public function branchOptions(): array
    {
        return Branch::query()->orderBy('name')->pluck('name', 'id')->all();
    }

    public function display(string $type, mixed $value): string
    {
        return match ($type) {
            'money' => Money::format((int) $value),
            'number' => is_float($value) && floor($value) !== $value ? number_format($value, 1) : number_format((float) $value),
            'percent' => round((float) $value, 1).'%',
            default => (string) $value,
        };
    }

    private function cell(string $type, mixed $value): string|int|float|bool|null
    {
        return RunDataExport::safe($type === 'money' ? Money::major((int) $value) : (is_scalar($value) || $value === null ? $value : (string) $value));
    }

    private function export(string $format): StreamedResponse
    {
        $report = $this->current();
        $rows = $this->rows();
        $name = str($report->title)->slug().'-'.$this->from.'-'.$this->until.'.'.$format;
        activity('reports')->causedBy(auth()->user())->event('report.exported')->withProperties(['report' => $report->key, 'format' => $format])->log('Report exported');

        return response()->streamDownload(function () use ($report, $rows, $format): void {
            if ($format === 'xlsx') {
                $writer = new Writer;
                $writer->openToFile('php://output');
                $writer->addRow(Row::fromValues(array_values(array_map(fn ($c) => $c[0], $report->columns))));
                foreach ($rows as $row) {
                    $writer->addRow(Row::fromValues(array_map(fn ($key, $c) => $this->cell($c[1], $row[$key] ?? null), array_keys($report->columns), $report->columns)));
                }
                $writer->close();

                return;
            }

            $out = fopen('php://output', 'w');
            fputcsv($out, array_map(fn ($c) => $c[0], $report->columns));
            foreach ($rows as $row) {
                fputcsv($out, array_map(fn ($key, $c) => $this->cell($c[1], $row[$key] ?? null), array_keys($report->columns), $report->columns));
            }
            fclose($out);
        }, (string) $name);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('csv')->label(__('Export CSV'))->icon('lucide-download')->color('gray')->action(fn (): StreamedResponse => $this->export('csv')),
            Action::make('xlsx')->label(__('Export XLSX'))->icon('lucide-download')->color('gray')->action(fn (): StreamedResponse => $this->export('xlsx')),
        ];
    }
}
