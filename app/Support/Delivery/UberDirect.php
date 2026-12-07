<?php

declare(strict_types=1);

namespace App\Support\Delivery;

use App\Actions\Orders\ChangeOrderStatus;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Models\Branch;
use App\Models\Integration;
use App\Models\Order;
use App\Models\User;
use App\Support\Payments\PaymentException;
use App\Support\Payments\RestaurantPayments;
use Illuminate\Validation\ValidationException;

/**
 * Website delivery with Uber Direct, per branch (integrations.provider = uber_direct, config encrypted).
 * Offered at checkout only when Direct is connected, the branch has an address and an online payment
 * method is connected. The courier is booked after payment: at once, or when the kitchen marks Ready.
 */
final class UberDirect
{
    public const string PROVIDER = 'uber_direct';

    public function integration(?Branch $branch = null): ?Integration
    {
        $branch ??= Branch::query()->where('is_default', true)->first();

        return $branch === null ? null : Integration::query()->where('provider', self::PROVIDER)->where('branch_id', $branch->id)->first();
    }

    public function client(Integration $i): UberDirectClient
    {
        $c = (array) $i->config;

        return new UberDirectClient((string) ($c['customer_id'] ?? ''), (string) ($c['client_id'] ?? ''), (string) ($c['client_secret'] ?? ''), ($c['test_mode'] ?? '1') === '1');
    }

    public function connected(?Integration $i): bool
    {
        return $i !== null && $i->is_enabled && ($i->config['status'] ?? '') === 'connected';
    }

    /** Why delivery is not offered, or null when it is. */
    public function unavailableReason(Branch $branch): ?string
    {
        return match (true) {
            ! $this->connected($this->integration($branch)) => __('Delivery is not set up yet.'),
            blank($branch->address_line1) || blank($branch->city) => __('Delivery is not set up yet.'),
            app(RestaurantPayments::class)->onlineMethods() === [] => __('Delivery needs online payment, which is not set up yet.'),
            default => null,
        };
    }

    /** @return array{street: string, city: string, state: string, postcode: string, country: string} */
    public function pickup(Branch $branch): array
    {
        return ['street' => trim($branch->address_line1.' '.$branch->address_line2), 'city' => (string) $branch->city, 'state' => (string) $branch->region,
            'postcode' => (string) $branch->postal_code, 'country' => (string) ($branch->country_code ?: tenant()?->getAttribute('country_code') ?: 'AU')];
    }

    /**
     * What the customer pays for delivery: the owner chooses customer / restaurant / split, and free above an amount.
     */
    public function customerFee(Integration $i, int $uberFee, int $subtotal): int
    {
        $c = (array) $i->config;
        $freeOver = (int) ($c['free_over_minor'] ?? 0);
        if ($freeOver > 0 && $subtotal >= $freeOver) {
            return 0;
        }

        return match ($c['fee_payer'] ?? 'customer') {
            'restaurant' => 0,
            'split' => intdiv($uberFee + 1, 2),
            default => $uberFee,
        };
    }

    public function minimumOrder(Integration $i): int
    {
        return (int) ($i->config['min_order_minor'] ?? 0);
    }

    /**
     * A price and ETA for this address. Out of range / no couriers → a clear message.
     *
     * @param  array<string, string>  $dropoff
     * @return array{id: string, fee: int, uber_fee: int, minutes: int|null, eta: string|null, expires: string|null}
     */
    public function quote(Branch $branch, array $dropoff, int $subtotal): array
    {
        $i = $this->integration($branch) ?? throw ValidationException::withMessages(['address' => __('Delivery is not set up yet.')]);
        try {
            $q = $this->client($i)->quote($this->pickup($branch), $dropoff, $branch->latitude !== null ? (float) $branch->latitude : null, $branch->longitude !== null ? (float) $branch->longitude : null);
        } catch (PaymentException $e) {
            report($e);
            $outOfRange = str_contains(strtolower($e->getMessage()), 'address') || str_contains(strtolower($e->getMessage()), 'range') || str_contains(strtolower($e->getMessage()), 'deliverable');
            throw ValidationException::withMessages(['address' => $outOfRange
                ? __('Sorry, we cannot deliver to this address. Try pickup instead.')
                : __('We could not get a delivery price right now. Please try again or choose pickup.')]);
        }

        return ['id' => $q['id'], 'fee' => $this->customerFee($i, $q['fee'], $subtotal), 'uber_fee' => $q['fee'], 'minutes' => $q['minutes'], 'eta' => $q['eta'], 'expires' => $q['expires']];
    }

    /** Book the courier for a paid delivery order (once). Errors are kept on the order for staff to see. */
    public function dispatch(Order $order): void
    {
        if ($order->type !== OrderType::Delivery || $order->delivery_provider_id !== null || $order->status === OrderStatus::AwaitingPayment) {
            return;
        }
        $branch = $order->branch()->firstOrFail();
        $i = $this->integration($branch);
        if (! $this->connected($i)) {
            return;
        }
        /** @var Integration $i */
        $address = (array) $order->delivery_address;
        $order->loadMissing('items');
        try {
            $d = $this->client($i)->create([
                'quote_id' => $address['quote_id'] ?? null,
                'pickup_name' => (string) tenant()?->getAttribute('name'), 'pickup_address' => UberDirectClient::address($this->pickup($branch)), 'pickup_phone_number' => (string) $branch->phone,
                'dropoff_name' => $order->customer_name, 'dropoff_address' => UberDirectClient::address($address), 'dropoff_phone_number' => (string) $order->customer_phone,
                'dropoff_notes' => (string) ($address['instructions'] ?? ''),
                'manifest_items' => $order->items->map(fn ($l) => ['name' => (string) $l->name, 'quantity' => (int) $l->quantity, 'size' => 'small'])->values()->all(),
                'manifest_reference' => '#'.$order->daily_number, 'external_id' => $order->reference,
            ]);
            $order->forceFill(['delivery_provider_id' => $d['id'], 'delivery_status' => $d['status'], 'delivery_tracking_url' => $d['tracking_url'], 'courier_name' => $d['courier'], 'delivery_error' => null])->save();
        } catch (PaymentException $e) {
            report($e);
            $order->forceFill(['delivery_error' => mb_substr($e->getMessage(), 0, 250)])->save();
        }
    }

    public function cancel(Order $order, ?User $by = null): void
    {
        $i = $this->integration($order->branch()->firstOrFail());
        if ($i === null || $order->delivery_provider_id === null) {
            return;
        }
        $this->client($i)->cancel($order->delivery_provider_id);
        $order->forceFill(['delivery_status' => 'canceled'])->save();
        activity('orders')->causedBy($by)->performedOn($order)->event('delivery.canceled')->log('Uber delivery cancelled');
    }

    /** "Ready" from the kitchen books the courier when the owner chose that. */
    public function dispatchWhenReady(Order $order): void
    {
        $i = $this->integration($order->branch()->first());
        if ($order->status === OrderStatus::Ready && ($i?->config['dispatch'] ?? 'ready') === 'ready') {
            $this->dispatch($order);
        }
    }

    /** After payment: book now when the owner chose "immediately". */
    public function dispatchWhenPaid(Order $order): void
    {
        $i = $this->integration($order->branch()->first());
        if (($i?->config['dispatch'] ?? 'ready') === 'immediate') {
            $this->dispatch($order);
        }
    }

    /**
     * Uber webhook (event.delivery_status / event.courier_update): keep the order's delivery in step.
     *
     * @param  array<string, mixed>  $event
     */
    public function apply(array $event): bool
    {
        $data = (array) ($event['data'] ?? $event);
        $id = (string) ($data['id'] ?? $event['delivery_id'] ?? '');
        $order = Order::query()->where('delivery_provider_id', $id)->first();
        if ($order === null) {
            return false;
        }
        $status = (string) ($data['status'] ?? $event['status'] ?? $order->delivery_status);
        $order->forceFill([
            'delivery_status' => $status,
            'delivery_tracking_url' => $data['tracking_url'] ?? $order->delivery_tracking_url,
            'courier_name' => $data['courier']['name'] ?? $order->courier_name,
        ])->save();

        $next = match ($status) {
            'pickup_complete', 'dropoff' => OrderStatus::OutForDelivery,
            'delivered' => OrderStatus::Completed,
            default => null,
        };
        if ($next !== null && $order->status !== $next && $order->status->canBecome($next, $order->type)) {
            app(ChangeOrderStatus::class)->handle($order, $next, null, __('Uber: :status', ['status' => $status]));
        }

        return true;
    }
}
