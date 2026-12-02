<?php

declare(strict_types=1);

namespace App\Billing;

use App\Billing\Contracts\PaymentGateway;
use App\Billing\Gateways\PayPalGateway;
use App\Billing\Gateways\StripeGateway;
use App\Enums\PaymentGateway as GatewayKey;
use App\Models\PlatformGateway;

/**
 * The subscription gateways. Credentials come from Platform > Payment gateways (encrypted in
 * platform_gateways) and fall back to .env (config/services.php).
 */
final class Gateways
{
    /** The gateways a restaurant can pay subscriptions with. */
    public const array SUPPORTED = [GatewayKey::Stripe, GatewayKey::PayPal];

    public function get(GatewayKey $key): PaymentGateway
    {
        return match ($key) {
            GatewayKey::Stripe => new StripeGateway($this->credentials($key)),
            GatewayKey::PayPal => new PayPalGateway($this->credentials($key)),
            default => throw new BillingException(__(':gateway does not take subscription payments.', ['gateway' => $key->value])),
        };
    }

    /** @return list<GatewayKey> Gateways that are switched on, have credentials and passed "Test connection", in display order. */
    public function available(): array
    {
        $rows = PlatformGateway::query()->orderBy('sort')->get()->keyBy(fn (PlatformGateway $g): string => $g->gateway->value);

        return array_values(array_filter(self::SUPPORTED, function (GatewayKey $key) use ($rows): bool {
            $row = $rows->get($key->value);

            return $row !== null && $row->is_enabled && $row->last_test_ok && $this->get($key)->configured();
        }));
    }

    /** @return array<string, mixed> */
    public function credentials(GatewayKey $key): array
    {
        $saved = PlatformGateway::query()->where('gateway', $key->value)->first();
        $fromEnv = match ($key) {
            GatewayKey::Stripe => (array) config('services.stripe'),
            GatewayKey::PayPal => (array) config('services.paypal'),
            default => [],
        };
        $creds = array_filter($saved->credentials ?? [], fn ($v): bool => $v !== null && $v !== '') + array_filter($fromEnv, fn ($v): bool => $v !== null && $v !== '');

        if ($key === GatewayKey::PayPal && $saved !== null) {
            $creds['mode'] = $saved->is_test_mode ? 'sandbox' : 'live';
        }

        return $creds;
    }
}
