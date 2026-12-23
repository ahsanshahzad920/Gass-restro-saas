<?php

declare(strict_types=1);

namespace App\Filament\Platform\Pages;

use App\Billing\Gateways;
use App\Billing\Metrics;
use App\Filament\Platform\Concerns\HasPlatformPermission;
use App\Models\Tenant;
use App\Support\Dashboard\PlatformOverview;
use App\Support\Settings\PlatformSettings;
use Carbon\CarbonImmutable;
use Filament\Pages\Dashboard as BaseDashboard;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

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

    /**
     * Things that need attention, each with one action. Setup items can be hidden for a day; queue/scheduler items only on
     * a developer machine (APP_ENV=local).
     *
     * @return list<array{key: string, text: string, action: string, url: string, dismissable: bool}>
     */
    public function alerts(): array
    {
        $s = app(PlatformSettings::class);
        $items = [];
        if (app(Gateways::class)->available() === []) {
            $items[] = ['key' => 'gateway', 'text' => __('No payment gateway is ready — signups can only start trials.'), 'action' => __('Set up payment gateway'), 'url' => url('admin/gateways'), 'dismissable' => true];
        }
        if ((string) $s->get('platform.legal_name') === '' || (string) $s->get('platform.address') === '' || (string) $s->get('platform.tax_id') === '') {
            $items[] = ['key' => 'seller', 'text' => __('Seller details are missing, so invoices cannot be tax invoices.'), 'action' => __('Add seller details'), 'url' => url('admin/settings').'?tab=invoicing', 'dismissable' => true];
        }
        if ((string) $s->get('platform.support_email') === '') {
            $items[] = ['key' => 'support', 'text' => __('No support email is set; the contact page cannot show one.'), 'action' => __('Set support email'), 'url' => url('admin/settings').'?tab=general', 'dismissable' => true];
        }
        $oldest = DB::table('jobs')->min('created_at');
        if ($oldest !== null && (int) $oldest < now()->subMinutes(10)->getTimestamp()) {
            $items[] = ['key' => 'queue', 'text' => __(':n jobs are waiting; emails, webhooks and invoices are not being processed.', ['n' => DB::table('jobs')->count()]), 'action' => __('Start queue worker'), 'url' => url('admin/health').'#queue', 'dismissable' => app()->isLocal()];
        }
        $beat = Cache::get('scheduler:heartbeat');
        if ($beat === null || CarbonImmutable::parse((string) $beat)->lt(now()->subMinutes(5))) {
            $items[] = ['key' => 'scheduler', 'text' => $beat === null ? __('The scheduler has never run on this server.') : __('The scheduler last ran :t.', ['t' => CarbonImmutable::parse((string) $beat)->diffForHumans()]), 'action' => __('Start scheduler'), 'url' => url('admin/health').'#scheduler', 'dismissable' => app()->isLocal()];
        }

        return array_values(array_filter($items, fn (array $i): bool => ! Cache::has('dash-alert:'.auth()->id().':'.$i['key'])));
    }

    public function dismissAlert(string $key): void
    {
        $item = collect($this->alerts())->firstWhere('key', $key);
        if ($item !== null && $item['dismissable']) {
            Cache::put('dash-alert:'.auth()->id().':'.$key, true, now()->addDay());
        }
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
