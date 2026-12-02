<?php

declare(strict_types=1);

namespace App\Filament\Platform\Pages;

use App\Billing\Metrics;
use App\Filament\Platform\Concerns\HasPlatformPermission;
use App\Filament\Platform\Widgets\OpsBanner;
use App\Models\Tenant;
use App\Support\Dashboard\PlatformOverview;
use Carbon\CarbonImmutable;
use Filament\Pages\Dashboard as BaseDashboard;
use Illuminate\Support\Facades\Cache;

/**
 * Platform overview in the "Soft Coral" layout: KPI cards, revenue mix ring, revenue bars, top plans, a table card
 * (payments / sign-ups / past due) and the team. Filters (currency, demo data, period toggles) live in card headers.
 */
class Dashboard extends BaseDashboard
{
    use HasPlatformPermission;

    protected static ?string $permission = 'dashboard.access';

    protected string $view = 'filament.platform.overview';

    public string $currency = 'AUD';

    public bool $demo = false;

    public string $revenueView = 'monthly';

    public string $tableView = 'payments';

    public function getTitle(): string
    {
        return __('Overview');
    }

    public function mount(): void
    {
        $currencies = $this->currencies();
        $this->currency = in_array('AUD', $currencies, true) ? 'AUD' : ($currencies[0] ?? 'AUD');
        // Off by default; each person's choice is remembered on their account.
        $this->demo = (bool) (auth()->user()?->preferences['dashboard_demo'] ?? false);
    }

    public function updatedDemo(bool $value): void
    {
        $user = auth()->user();
        $user?->forceFill(['preferences' => ['dashboard_demo' => $value] + (array) $user->preferences])->save();
    }

    /** @return list<string> */
    public function currencies(): array
    {
        return app(Metrics::class)->currencies() ?: ['USD'];
    }

    public function overview(): PlatformOverview
    {
        return new PlatformOverview(in_array($this->currency, $this->currencies(), true) ? $this->currency : 'AUD', $this->demo);
    }

    /** @return list<string> Queue/scheduler problems (dismissable for 24 h on a developer machine). */
    public function alerts(): array
    {
        return array_merge(array_map(fn (array $s): string => $s[0], (new OpsBanner)->setup()), (new OpsBanner)->problems());
    }

    public function dismissAlerts(): void
    {
        (new OpsBanner)->dismiss();
    }

    /** True when there are restaurants but every one is demo or test data, so "demo off" would show only zeros. */
    public static function onlyDemoData(): bool
    {
        return once(fn (): bool => Tenant::query()->exists() && ! Tenant::query()->where('is_demo', false)->where('is_test', false)->exists());
    }

    /**
     * Shared by the older dashboard widgets and reports.
     *
     * @param  array<string, mixed>|null  $filters
     * @return array{from: CarbonImmutable, until: CarbonImmutable, months: int, currency: string, metrics: Metrics}
     */
    public static function resolve(?array $filters): array
    {
        $f = $filters ?? [];
        $until = now()->toImmutable();
        $from = match ($f['range'] ?? '12m') {
            '30d' => $until->subDays(30),
            '90d' => $until->subDays(90),
            'custom' => isset($f['from']) ? CarbonImmutable::parse($f['from']) : $until->subYear(),
            default => $until->startOfMonth()->subMonths(11),
        };
        if (($f['range'] ?? null) === 'custom' && isset($f['until'])) {
            $until = CarbonImmutable::parse($f['until'])->endOfDay();
        }

        return [
            'from' => $from, 'until' => $until, 'months' => Metrics::monthsBetween($from, $until),
            'currency' => (string) ($f['currency'] ?? 'AUD'),
            'metrics' => app(Metrics::class)->including((bool) ($f['demo'] ?? false)),
        ];
    }

    public static function dismissedAlerts(): bool
    {
        return app()->isLocal() && Cache::has('ops-banner:dismissed:'.auth()->id());
    }
}
