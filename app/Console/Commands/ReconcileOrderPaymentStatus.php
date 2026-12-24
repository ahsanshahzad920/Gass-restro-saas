<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Tenant;
use Illuminate\Console\Command;

/**
 * Finds orders whose stored payment_status disagrees with the computed money position
 * (captured payments vs total/refunds) and, with --apply, corrects them. Gateway-flow states
 * (authorized/failed/canceled) are left alone. Dry-run by default.
 */
class ReconcileOrderPaymentStatus extends Command
{
    protected $signature = 'orders:reconcile-payment-status {--tenant= : Restaurant slug (default: all)} {--apply : Write the fixes}';

    protected $description = 'Report (and with --apply, fix) orders whose payment_status disagrees with the captured payments.';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $tenants = $this->option('tenant')
            ? Tenant::query()->where('slug', (string) $this->option('tenant'))->get()
            : Tenant::query()->get();

        $total = 0;
        foreach ($tenants as $tenant) {
            $tenant->run(function () use ($tenant, $apply, &$total): void {
                $count = 0;
                Order::query()->with('payments')->chunkById(200, function ($orders) use ($apply, &$count): void {
                    foreach ($orders as $order) {
                        // Don't touch in-flight gateway states.
                        if (in_array($order->payment_status, [PaymentStatus::Authorized, PaymentStatus::Failed, PaymentStatus::Canceled], true)) {
                            continue;
                        }
                        $correct = $this->correctStatus($order);
                        if ($order->payment_status === $correct) {
                            continue;
                        }
                        $this->line(sprintf('  %s %s: %s → %s', $order->reference, '#'.$order->daily_number, $order->payment_status->value, $correct->value));
                        $count++;
                        if ($apply) {
                            $order->forceFill(['payment_status' => $correct])->save();
                        }
                    }
                });
                if ($count > 0) {
                    $this->info(sprintf('%s: %d order(s) %s.', $tenant->slug, $count, $apply ? 'fixed' : 'mismatched'));
                }
                $total += $count;
            });
        }

        $this->info(sprintf('%s %d order(s) across %d restaurant(s).', $apply ? 'Fixed' : 'Found', $total, $tenants->count()));

        return self::SUCCESS;
    }

    private function correctStatus(Order $order): PaymentStatus
    {
        $captured = $order->capturedMinor();
        $refunded = (int) $order->refunded_minor;
        $total = (int) $order->total_minor;

        return match (true) {
            $refunded > 0 && $refunded >= $captured && $captured > 0 => PaymentStatus::Refunded,
            $refunded > 0 => PaymentStatus::PartiallyRefunded,
            $captured >= $total && $total > 0 => PaymentStatus::Paid,
            default => PaymentStatus::Pending,
        };
    }
}
