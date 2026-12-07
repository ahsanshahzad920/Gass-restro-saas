<?php

declare(strict_types=1);

namespace App\Support\Payments;

use App\Actions\Orders\ChangeOrderStatus;
use App\Actions\Orders\TakePayment;
use App\Enums\OrderStatus;
use App\Enums\PaymentGateway as Key;
use App\Models\Currency;
use App\Models\Membership;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\Tenant;
use App\Models\TenantGateway;
use App\Models\User;
use App\Support\Delivery\UberDirect;
use App\Support\Modules\TenantModules;
use App\Support\Notifications\NotificationHub;
use App\Support\Printing\Printing;
use Illuminate\Validation\ValidationException;

/**
 * Online payments with the restaurant's OWN Stripe and PayPal accounts (no Connect / multiparty):
 * keys saved encrypted, tested with a real call, webhooks registered in the restaurant's account,
 * orders paid only after the provider confirms, refunds with the same keys. Always the current tenant's.
 */
final class RestaurantPayments
{
    public const string CONNECTED = 'connected';

    public const string INVALID = 'invalid';

    public const string NOT_SET = 'not_set';

    public function row(Key $key): TenantGateway
    {
        return TenantGateway::query()->where('gateway', $key->value)->first()
            ?? (new TenantGateway)->forceFill(['gateway' => $key, 'is_enabled' => $key === Key::Offline, 'is_test_mode' => true, 'status' => self::NOT_SET]);
    }

    /** "Pay at pickup / at the table" is on unless the owner turned it off. */
    public function payAtCounter(): bool
    {
        $row = TenantGateway::query()->where('gateway', Key::Offline->value)->first();

        return $row === null || $row->is_enabled;
    }

    public function connected(Key $key): bool
    {
        $row = TenantGateway::query()->where('gateway', $key->value)->first();

        return $row !== null && $row->is_enabled && $row->status === self::CONNECTED;
    }

    /** @return list<string> 'stripe', 'paypal' (enabled and connected) */
    public function onlineMethods(): array
    {
        return array_values(array_filter(['stripe', 'paypal'], fn (string $k): bool => $this->connected(Key::from($k))));
    }

    public function stripe(): StripeAccount
    {
        $row = $this->row(Key::Stripe);
        $c = (array) $row->credentials;

        return new StripeAccount((string) ($c['secret'] ?? ''), (string) ($c['publishable'] ?? ''), $row->is_test_mode);
    }

    public function publishableKey(): string
    {
        return (string) ($this->row(Key::Stripe)->credentials['publishable'] ?? '');
    }

    public function paypal(): PayPalAccount
    {
        $row = $this->row(Key::PayPal);
        $c = (array) $row->credentials;

        return new PayPalAccount((string) ($c['client_id'] ?? ''), (string) ($c['secret'] ?? ''), $row->is_test_mode);
    }

    public function paypalClientId(): string
    {
        return (string) ($this->row(Key::PayPal)->credentials['client_id'] ?? '');
    }

    /** Last 4 characters of a saved secret, for the settings form. */
    public function hint(Key $key, string $field): ?string
    {
        $value = (string) ($this->row($key)->credentials[$field] ?? '');

        return $value === '' ? null : '…'.substr($value, -4);
    }

    /**
     * Saves one method: empty secret fields keep the saved ones. Tests the keys, rejects keys of the
     * wrong mode, re-registers the webhook when keys changed (deleting the old one). Audit-logged.
     *
     * @param  array<string, mixed>  $data
     */
    public function save(Key $key, array $data, ?User $by = null): TenantGateway
    {
        if ($key === Key::Offline) {
            $row = $this->row($key);
            $row->forceFill(['is_enabled' => (bool) ($data['is_enabled'] ?? true), 'status' => self::CONNECTED])->save();
            $this->log($row, $by);

            return $row;
        }

        $row = $this->row($key);
        $old = (array) $row->credentials;
        $fields = $key === Key::Stripe ? ['publishable', 'secret'] : ['client_id', 'secret'];
        $new = $old;
        foreach ($fields as $f) {
            if (filled($data[$f] ?? null)) {
                $new[$f] = trim((string) $data[$f]);
            }
        }
        $testMode = (bool) ($data['is_test_mode'] ?? true);
        $keysChanged = array_intersect_key($new, array_flip($fields)) !== array_intersect_key($old, array_flip($fields)) || $testMode !== $row->is_test_mode;
        $row->forceFill(['is_enabled' => (bool) ($data['is_enabled'] ?? false), 'is_test_mode' => $testMode]);

        if (blank($new[$fields[0]] ?? null) || blank($new['secret'] ?? null)) {
            $row->forceFill(['credentials' => $new, 'status' => self::NOT_SET, 'account_name' => null])->save();
            $this->log($row, $by);

            return $row;
        }

        if ($key === Key::Stripe) {
            $error = (new StripeAccount($new['secret'], $new['publishable'], $testMode))->modeError();
            if ($error !== null) {
                throw ValidationException::withMessages(['secret' => $error]);
            }
        }

        try {
            $account = $key === Key::Stripe ? new StripeAccount($new['secret'], $new['publishable'], $testMode) : new PayPalAccount($new['client_id'], $new['secret'], $testMode);
            $name = $account->test();
        } catch (PaymentException $e) {
            // Keys that fail are never stored: the saved (working) keys stay as they were.
            throw ValidationException::withMessages(['secret' => __('Invalid keys: :reason', ['reason' => $e->getMessage()])]);
        }

        $webhookError = $row->webhook_error;
        if ($keysChanged || blank($old['webhook_id'] ?? null)) {
            // The old webhook lives in the old account: remove it with the old keys (best effort).
            if (filled($old['webhook_id'] ?? null)) {
                try {
                    $key === Key::Stripe ? (new StripeAccount((string) $old['secret'], (string) ($old['publishable'] ?? ''), $row->getOriginal('is_test_mode') ?? true))->deleteWebhook((string) $old['webhook_id'])
                        : (new PayPalAccount((string) $old['client_id'], (string) $old['secret'], (bool) ($row->getOriginal('is_test_mode') ?? true)))->deleteWebhook((string) $old['webhook_id']);
                } catch (PaymentException) {
                }
            }
            unset($new['webhook_id'], $new['webhook_secret']);
            try {
                if ($account instanceof StripeAccount) {
                    $hook = $account->createWebhook($this->webhookUrl($key));
                    $new['webhook_id'] = $hook['id'];
                    $new['webhook_secret'] = $hook['secret'];
                } else {
                    $new['webhook_id'] = $account->createWebhook($this->webhookUrl($key));
                }
                $webhookError = null;
            } catch (PaymentException $e) {
                // Payments still work (we confirm with the provider directly); the owner sees why the webhook is missing.
                $webhookError = mb_substr($e->getMessage(), 0, 250);
            }
        }

        $row->forceFill(['credentials' => $new, 'status' => self::CONNECTED, 'account_name' => mb_substr($name, 0, 250), 'webhook_error' => $webhookError, 'checked_at' => now()])->save();
        $this->log($row, $by);

        return $row;
    }

    /** "Remove keys": deletes our webhook in the provider account (best effort), forgets the keys, turns the method off. */
    public function remove(Key $key, ?User $by = null): void
    {
        $row = TenantGateway::query()->where('gateway', $key->value)->first();
        if ($row === null) {
            return;
        }
        $c = (array) $row->credentials;
        if (filled($c['webhook_id'] ?? null) && filled($c['secret'] ?? null)) {
            try {
                $key === Key::Stripe
                    ? (new StripeAccount((string) $c['secret'], (string) ($c['publishable'] ?? ''), $row->is_test_mode))->deleteWebhook((string) $c['webhook_id'])
                    : (new PayPalAccount((string) ($c['client_id'] ?? ''), (string) $c['secret'], $row->is_test_mode))->deleteWebhook((string) $c['webhook_id']);
            } catch (PaymentException $e) {
                report($e);
            }
        }
        $row->forceFill(['credentials' => null, 'is_enabled' => false, 'status' => self::NOT_SET, 'account_name' => null, 'webhook_error' => null, 'checked_at' => null])->save();
        activity('settings')->causedBy($by ?? auth()->user())->performedOn($row)->event('payments.keys_removed')->withProperties(['gateway' => $key->value])->log('Payment keys removed');
    }

    public function webhookUrl(Key $key): string
    {
        $tenant = tenant();

        return rtrim((string) config('app.url'), '/').'/webhooks/'.$key->value.'/'.($tenant instanceof Tenant ? $tenant->ulid : '');
    }

    public function decimals(string $currency): int
    {
        return (int) (Currency::query()->where('code', strtoupper($currency))->value('decimals') ?? 2);
    }

    /**
     * The provider confirmed the money: record the payment once (idempotent by reference) and send the
     * order to the kitchen (Awaiting payment → New). Unpaid online orders never reach the KDS.
     */
    public function markPaid(Order $order, Key $key, string $reference, int $amountMinor): void
    {
        if (OrderPayment::query()->where('order_id', $order->id)->where('gateway_reference', $reference)->exists()) {
            return;
        }
        app(TakePayment::class)->pay($order, 'online', min($amountMinor, $order->total_minor), reference: $reference, gateway: $key);
        $order->refresh();
        if ($order->status === OrderStatus::AwaitingPayment) {
            app(ChangeOrderStatus::class)->handle($order, OrderStatus::New, null, __('Paid online'));
            $tenant = tenant();
            if ($tenant instanceof Tenant && app(TenantModules::class)->enabled($tenant, 'pos')) {
                app(Printing::class)->kitchen($order->refresh());
            }
            $this->notifyStaff($order->refresh());
            app(UberDirect::class)->dispatchWhenPaid($order);
        }
    }

    /** Refund on the provider first (the restaurant's keys), then record it. */
    public function refund(OrderPayment $payment, int $amountMinor, string $reason, ?int $reasonId = null, ?User $by = null): void
    {
        $reference = null;
        if ($payment->method === 'online' && filled($payment->gateway_reference)) {
            $order = $payment->order()->firstOrFail();
            $reference = match ($payment->gateway) {
                Key::Stripe => $this->stripe()->refund((string) $payment->gateway_reference, $amountMinor),
                Key::PayPal => $this->paypal()->refund((string) $payment->gateway_reference, $amountMinor, $order->currency_code, $this->decimals($order->currency_code)),
                default => null,
            };
        }
        app(TakePayment::class)->refund($payment, $amountMinor, $reason, $reasonId, $by, $reference);
    }

    public function notifyStaff(Order $order): void
    {
        $users = User::query()->whereIn('id', Membership::query()->where('status', 'active')->select('user_id'))->get()->filter(fn ($u) => $u->can('orders.viewAny'));
        app(NotificationHub::class)->send($users, 'orders.new_online', __('New order #:n', ['n' => $order->daily_number]),
            $order->table_name ? __('Table :name ordered online.', ['name' => $order->table_name]) : __(':name ordered for pickup.', ['name' => $order->customer_name]));
    }

    private function log(TenantGateway $row, ?User $by): void
    {
        // Never the keys themselves: only what changed state.
        activity('settings')->causedBy($by ?? auth()->user())->performedOn($row)->event('payments.saved')
            ->withProperties(['gateway' => $row->gateway->value, 'enabled' => $row->is_enabled, 'test_mode' => $row->is_test_mode, 'status' => $row->status])->log('Payment settings saved');
    }
}
