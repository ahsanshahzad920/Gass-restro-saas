<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Reports;

use App\Enums\OrderStatus;
use App\Filament\Restaurant\Concerns\Money;
use App\Filament\Restaurant\RestaurantResource;
use App\Jobs\RunDataExport;
use App\Models\Branch;
use App\Models\Order;
use App\Support\Branches\BusinessDay;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/**
 * One report = filters (branch, business days) + rows + columns + an optional chart + CSV export.
 * Dates are business days, so a 01:30 sale counts for the previous day as everywhere else.
 */
abstract class ReportPage extends Page
{
    protected static string|UnitEnum|null $navigationGroup = 'Reports';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-chart-no-axes-column';

    protected string $view = 'filament.restaurant.report';

    #[Url]
    public ?int $branch = null;

    #[Url]
    public ?string $from = null;

    #[Url]
    public ?string $until = null;

    abstract public static function title(): string;

    /** @return array<string, array{0: string, 1: string}> key => [label, money|number|text] */
    abstract public function columns(): array;

    /** @return list<array<string, mixed>> */
    abstract public function rows(): array;

    /** @return array{title: string, labels: list<string>, series: array<string, list<int|float>>, money?: bool}|null */
    public function chart(): ?array
    {
        return null;
    }

    public static function getNavigationLabel(): string
    {
        return static::title();
    }

    public function getTitle(): string
    {
        return static::title();
    }

    public static function canAccess(): bool
    {
        return RestaurantResource::moduleOn('reports') && (auth()->user()?->can('reports.view') ?? false);
    }

    public function mount(): void
    {
        $branch = Branch::query()->where('is_default', true)->first();
        $today = $branch !== null ? BusinessDay::of($branch) : now()->toImmutable();
        $this->until ??= $today->toDateString();
        $this->from ??= $today->subDays(6)->toDateString();
    }

    /**
     * Orders in range and branch, cancelled ones left out.
     *
     * @return Builder<Order>
     */
    protected function orders(): Builder
    {
        return Order::query()
            ->where('status', '!=', OrderStatus::Cancelled)
            ->whereBetween('business_date', [(string) $this->from, (string) $this->until])
            ->when($this->branch, fn (Builder $q) => $q->where('branch_id', $this->branch));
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
            'number' => is_float($value) ? number_format($value, 2) : number_format((int) $value),
            default => (string) $value,
        };
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('csv')->label(__('Export CSV'))->icon('lucide-download')->color('gray')
                ->action(function (): StreamedResponse {
                    $columns = $this->columns();
                    $rows = $this->rows();
                    $name = str(static::title())->slug().'-'.$this->from.'-'.$this->until.'.csv';
                    activity('reports')->causedBy(auth()->user())->event('report.exported')->withProperties(['report' => static::title(), 'from' => $this->from, 'until' => $this->until])->log('Report exported');

                    return response()->streamDownload(function () use ($columns, $rows): void {
                        $out = fopen('php://output', 'w');
                        fputcsv($out, array_map(fn ($c) => $c[0], $columns));
                        foreach ($rows as $row) {
                            fputcsv($out, array_map(fn ($key, $c) => RunDataExport::safe($c[1] === 'money' ? ((int) ($row[$key] ?? 0)) / 100 : ($row[$key] ?? '')), array_keys($columns), $columns));
                        }
                        fclose($out);
                    }, (string) $name, ['Content-Type' => 'text/csv']);
                }),
        ];
    }
}
