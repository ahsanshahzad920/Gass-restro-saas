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
        $pending = DB::table('jobs')->count();
        $oldest = DB::table('jobs')->min('created_at');
        $failed = DB::table('failed_jobs')->count();
        $hooksFailed = WebhookEvent::query()->where('status', WebhookStatus::Failed)->count();
        $lastHook = WebhookEvent::query()->latest('id')->value('created_at');
        $heartbeat = Cache::get('billing:lifecycle:ran');
        $backup = PlatformBackup::query()->latest('id')->first();
        $free = @disk_free_space(storage_path());
        $total = @disk_total_space(storage_path());
        $gateways = app(Gateways::class)->available();

        return [
            ['label' => __('Queue'), 'value' => __(':n waiting', ['n' => $pending]), 'ok' => $oldest === null || (int) $oldest > now()->subMinutes(10)->getTimestamp(), 'hint' => __('Jobs older than 10 minutes mean no worker is running (php artisan queue:work).')],
            ['label' => __('Failed jobs'), 'value' => (string) $failed, 'ok' => $failed === 0],
            ['label' => __('Billing webhooks'), 'value' => __(':n failed · last received :when', ['n' => $hooksFailed, 'when' => $lastHook?->diffForHumans() ?? __('never')]), 'ok' => $hooksFailed === 0],
            ['label' => __('Scheduler'), 'value' => $heartbeat ? __('billing:lifecycle ran :when', ['when' => CarbonImmutable::parse($heartbeat)->diffForHumans()]) : __('No run recorded'), 'ok' => $heartbeat !== null && CarbonImmutable::parse($heartbeat)->gt(now()->subHours(2)), 'hint' => __('Cron must run php artisan schedule:run every minute.')],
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
        return [
            Action::make('retryFailed')->label(__('Retry failed jobs'))->icon('lucide-rotate-ccw')->color('gray')->authorize(fn (): bool => auth()->user()?->canPlatform('webhooks.reprocess') ?? false)
                ->requiresConfirmation()
                ->action(function (): void {
                    Artisan::call('queue:retry', ['id' => ['all']]);
                    Notification::make()->title(__('Failed jobs queued again.'))->success()->send();
                }),
        ];
    }
}
