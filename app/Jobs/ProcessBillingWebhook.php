<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Billing\Gateways;
use App\Enums\WebhookStatus;
use App\Models\WebhookEvent;
use App\Support\Platform\PlatformAlerts;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Applies one stored billing webhook. Retried with back-off; failures stay visible on Platform > System health. */
final class ProcessBillingWebhook implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [10, 60, 300, 900];

    public function __construct(public readonly int $eventId)
    {
        $this->onQueue('webhooks');
    }

    public function handle(Gateways $gateways): void
    {
        $event = WebhookEvent::query()->find($this->eventId);
        if ($event === null || $event->status === WebhookStatus::Processed) {
            return;
        }

        $event->forceFill(['attempts' => $event->attempts + 1])->save();
        $started = hrtime(true);

        try {
            $handled = $gateways->get($event->gateway)->handleWebhook($event);
            $event->forceFill(['status' => $handled ? WebhookStatus::Processed : WebhookStatus::Ignored, 'processed_at' => now(), 'error' => null, 'processing_ms' => (int) ((hrtime(true) - $started) / 1_000_000)])->save();
        } catch (Throwable $e) {
            $event->forceFill(['status' => WebhookStatus::Failed, 'error' => mb_substr($e->getMessage(), 0, 2000), 'processing_ms' => (int) ((hrtime(true) - $started) / 1_000_000)])->save();

            if ($this->attempts() >= $this->tries) {
                PlatformAlerts::send('webhook_failed', __('Webhook failed: :t', ['t' => $event->event_type]), mb_substr($e->getMessage(), 0, 200), url('admin/webhooks'), 'webhooks.view_any');
            }

            throw $e;
        }
    }
}
