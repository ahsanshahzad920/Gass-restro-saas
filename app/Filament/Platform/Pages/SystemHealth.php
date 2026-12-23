<?php

declare(strict_types=1);

namespace App\Filament\Platform\Pages;

use App\Billing\Gateways;
use App\Enums\WebhookStatus;
use App\Filament\Platform\Concerns\HasPlatformPermission;
use App\Jobs\ProcessBillingWebhook;
use App\Models\PlatformBackup;
use App\Models\WebhookEvent;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use UnitEnum;

/** Queue, failed jobs, billing webhooks, scheduler heartbeat, backups, disk and versions on one screen. */
class SystemHealth extends Page
{
    use HasPlatformPermission;

    protected static ?string $permission = 'system_health.view';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-heart-pulse';

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected static ?int $navigationSort = 40;

    protected static ?string $slug = 'health';

    protected string $view = 'filament.platform.system-health';

    public static function getNavigationLabel(): string
    {
        return __('System health');
    }

    public function getTitle(): string
    {
        return __('System health');
    }

    /** @return list<array{label: string, value: string, ok: bool, hint?: string}> */
    public function checks(): array
    {
        // Cached briefly: disk_free/total_space can take seconds on some hosts, and this page was
        // taking ~11s. A 30s cache keeps it snappy while staying fresh enough for an ops dashboard.
        return Cache::remember('platform:health:checks', 30, fn (): array => $this->computeChecks());
    }

    /** @return list<array{label: string, value: string, ok: bool, hint?: string}> */
    private function computeChecks(): array
    {
        $pending = DB::table('jobs')->count();
        $oldest = DB::table('jobs')->min('created_at');
        $failed = DB::table('failed_jobs')->count();
        $hooksFailed = WebhookEvent::query()->where('status', WebhookStatus::Failed)->count();
        $lastHook = WebhookEvent::query()->latest('id')->value('created_at');
        // The per-minute scheduler heartbeat (routes/console.php), written to the shared cache store. This is
        // the same key the dashboard ops banner reads, so both agree on whether the scheduler is running.
        $heartbeat = Cache::get('scheduler:heartbeat');
        $backup = PlatformBackup::query()->latest('id')->first();
        $free = @disk_free_space(storage_path());
        $total = @disk_total_space(storage_path());
        $gateways = app(Gateways::class)->available();

        return [
            ['label' => __('Queue'), 'value' => __(':n waiting', ['n' => $pending]), 'ok' => $oldest === null || (int) $oldest > now()->subMinutes(10)->getTimestamp(), 'hint' => __('Jobs older than 10 minutes mean no worker is running.'), 'anchor' => 'queue', 'command' => 'php artisan queue:work --tries=3 --timeout=120'],
            ['label' => __('Failed jobs'), 'value' => (string) $failed, 'ok' => $failed === 0],
            ['label' => __('Billing webhooks'), 'value' => __(':n failed · last received :when', ['n' => $hooksFailed, 'when' => $lastHook?->diffForHumans() ?? __('never')]), 'ok' => $hooksFailed === 0],
            ['label' => __('Scheduler'), 'value' => $heartbeat ? __('Last run: :when', ['when' => CarbonImmutable::parse($heartbeat)->diffForHumans()]) : __('Not running / has never run'), 'ok' => $heartbeat !== null && CarbonImmutable::parse($heartbeat)->gt(now()->subMinutes(5)), 'hint' => __('Cron must run schedule:run every minute (locally, schedule:work).'), 'anchor' => 'scheduler', 'command' => "php artisan schedule:work\n# production cron (every minute):\n* * * * * cd ".base_path()." && php artisan schedule:run >> /dev/null 2>&1"],
            ['label' => __('Payment gateways'), 'value' => $gateways === [] ? __('None set up') : implode(', ', array_map(fn ($g): string => $g->name, $gateways)), 'ok' => $gateways !== []],
            ['label' => __('Latest database backup'), 'value' => $backup?->created_at?->diffForHumans() ?? __('None'), 'ok' => $backup !== null && $backup->created_at->gt(now()->subDays(2)) === true],
            ['label' => __('Disk free'), 'value' => $free && $total ? round($free / 1073741824, 1).' GB / '.round($total / 1073741824, 1).' GB' : '—', 'ok' => ! $free || ! $total || $free / $total > 0.1],
            ['label' => __('Mail'), 'value' => (string) config('mail.default'), 'ok' => ! in_array(config('mail.default'), ['log', 'array'], true) || ! app()->isProduction()],
            ['label' => __('Versions'), 'value' => 'PHP '.PHP_VERSION.' · Laravel '.app()->version(), 'ok' => true],
        ];
    }

    /** @return Collection<int, WebhookEvent> */
    public function failedHooks()
    {
        return WebhookEvent::query()->where('status', WebhookStatus::Failed)->latest('id')->limit(20)->get();
    }

    public function retryHook(int $id): void
    {
        abort_unless(auth()->user()?->canPlatform('webhooks.reprocess') ?? false, 403, __('You do not have permission to reprocess webhooks.'));
        WebhookEvent::query()->whereKey($id)->update(['status' => WebhookStatus::Received]);
        ProcessBillingWebhook::dispatch($id);
        Notification::make()->title(__('Queued again.'))->success()->send();
    }

    protected function getHeaderActions(): array
    {
        $commands = fn (string $heading, string $body): Action => Action::make(Str::camel($heading))
            ->label($heading)->icon('lucide-terminal')->color('gray')
            ->modalHeading($heading)->modalSubmitAction(false)->modalCancelActionLabel(__('Close'))
            ->modalContent(new HtmlString('<pre style="white-space:pre-wrap;padding:12px;border-radius:8px;background:var(--card-tint,#f1f8f4);font-size:13px;line-height:1.6">'.e($body).'</pre>'));

        return [
            $commands(__('Start queue worker'),
                "# Development (foreground):\nphp artisan queue:work --tries=3 --timeout=120\n\n# Production (Supervisor): deploy/supervisor/dinein-worker.conf\nsudo supervisorctl reread && sudo supervisorctl update && sudo supervisorctl start dinein-worker:*\n\n# After each deploy:\nphp artisan queue:restart"),
            $commands(__('Start scheduler'),
                "# Development (foreground):\nphp artisan schedule:work\n\n# Production (cron, every minute):\n* * * * * cd ".base_path()." && php artisan schedule:run >> /dev/null 2>&1"),
            Action::make('retryFailed')->label(__('Retry failed jobs'))->icon('lucide-rotate-ccw')->color('gray')->authorize(fn (): bool => auth()->user()?->canPlatform('webhooks.reprocess') ?? false)
                ->requiresConfirmation()
                ->action(function (): void {
                    Artisan::call('queue:retry', ['id' => ['all']]);
                    Notification::make()->title(__('Failed jobs queued again.'))->success()->send();
                }),
        ];
    }
}
