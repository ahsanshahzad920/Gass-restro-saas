<?php

declare(strict_types=1);

namespace App\Filament\Platform\Pages;

use App\Billing\Metrics;
use App\Filament\Platform\Concerns\HasPlatformPermission;
use App\Models\SubscriptionPayment;
use App\Support\Money\Money;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Pages\Page;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/** Month by month: net revenue per currency, new restaurants and paying restaurants lost; CSV of payments. */
class Reports extends Page
{
    use HasPlatformPermission;

    protected static ?string $permission = 'reports.view';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-chart-column';

    protected static string|UnitEnum|null $navigationGroup = 'Reports';

    protected static ?int $navigationSort = 10;

    protected static ?string $slug = 'reports';

    protected string $view = 'filament.platform.reports';

    public static function getNavigationLabel(): string
    {
        return __('Revenue & growth');
    }

    public function getTitle(): string
    {
        return __('Revenue & growth');
    }

    /** @return array{currencies: list<string>, rows: list<array{month: string, revenue: list<string>, signups: int, churned: int}>, mrr: list<string>} */
    public function report(): array
    {
        $m = app(Metrics::class);
        $currencies = $m->currencies();
        $revenue = array_combine($currencies, array_map(fn (string $c): array => $m->revenueByMonth($c), $currencies)) ?: [];
        $signups = $m->signupsByMonth();
        $churn = $m->churnByMonth();

        $rows = [];
        foreach (array_reverse(array_keys($signups)) as $month) {
            $rows[] = [
                'month' => CarbonImmutable::createFromFormat('Y-m', $month)->format('F Y'),
                'revenue' => array_map(fn (array $byMonth, string $c): string => (new Money($byMonth[$month] ?? 0, $c))->format(), $revenue, array_keys($revenue)),
                'signups' => $signups[$month],
                'churned' => $churn[$month] ?? 0,
            ];
        }

        return [
            'currencies' => $currencies,
            'rows' => $rows,
            'mrr' => array_map(fn (int $v, string $c): string => (new Money($v, $c))->format(), $m->mrr(), array_keys($m->mrr())),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('csv')->label(__('Download payments (CSV)'))->icon('lucide-download')->authorize(fn (): bool => auth()->user()?->canPlatform('reports.export') ?? false)
                ->schema([
                    DatePicker::make('from')->label(__('From'))->required()->default(now()->startOfYear()),
                    DatePicker::make('to')->label(__('To'))->required()->default(now()),
                ])
                ->action(fn (array $data): StreamedResponse => response()->streamDownload(function () use ($data): void {
                    $out = fopen('php://output', 'w');
                    fputcsv($out, ['paid_at', 'restaurant', 'plan', 'invoice', 'gateway', 'currency', 'amount', 'refunded', 'net', 'status']);
                    SubscriptionPayment::withoutTenancy()->with(['subscription' => fn ($q) => $q->withoutGlobalScopes(), 'subscription.tenant', 'subscription.plan', 'invoice' => fn ($q) => $q->withoutGlobalScopes()])
                        ->whereBetween('paid_at', [CarbonImmutable::parse($data['from'])->startOfDay(), CarbonImmutable::parse($data['to'])->endOfDay()])
                        ->orderBy('paid_at')
                        ->chunk(500, function ($payments) use ($out): void {
                            foreach ($payments as $p) {
                                fputcsv($out, [
                                    $p->paid_at?->toDateTimeString(), $p->subscription->tenant->name ?? '', $p->subscription->plan->name ?? '', $p->invoice->number ?? '',
                                    $p->gateway->value, $p->currency_code,
                                    (new Money($p->amount_minor, $p->currency_code))->toDecimal(), (new Money($p->refunded_minor, $p->currency_code))->toDecimal(),
                                    (new Money($p->amount_minor - $p->refunded_minor, $p->currency_code))->toDecimal(), $p->status->value,
                                ]);
                            }
                        });
                    fclose($out);
                }, 'payments-'.$data['from'].'-'.$data['to'].'.csv', ['Content-Type' => 'text/csv'])),
        ];
    }
}
