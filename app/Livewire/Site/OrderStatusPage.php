<?php

declare(strict_types=1);

namespace App\Livewire\Site;

use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentGateway;
use App\Models\Customer;
use App\Models\Order;
use App\Support\Payments\PaymentException;
use App\Support\Payments\RestaurantPayments;
use App\Support\Website\Website;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * /order/{reference}: the live tracker after checkout (Received → Preparing → Ready / On the way).
 * The reference is random (10 characters), so the link itself is the key; it shows no phone or address.
 */
#[Layout('components.layouts.site')]
class OrderStatusPage extends Component
{
    public string $reference;

    public function mount(string $reference): void
    {
        abort_unless(Order::query()->where('reference', strtoupper($reference))->exists(), 404);
        $this->reference = strtoupper($reference);
        $this->confirmPayment();
    }

    /** Back from Stripe (or a webhook was slow): ask Stripe directly; paid only when it says succeeded. */
    private function confirmPayment(): void
    {
        $order = $this->order();
        if ($order->status !== OrderStatus::AwaitingPayment || $order->payment_gateway !== PaymentGateway::Stripe || $order->payment_reference === null || ! $this->mine($order)) {
            return;
        }
        try {
            $intent = app(RestaurantPayments::class)->stripe()->intent($order->payment_reference);
        } catch (PaymentException $e) {
            report($e);

            return;
        }
        if (($intent['status'] ?? '') === 'succeeded') {
            app(RestaurantPayments::class)->markPaid($order, PaymentGateway::Stripe, (string) $intent['id'], (int) ($intent['amount_received'] ?? 0));
        }
    }

    public function order(): Order
    {
        return Order::query()->with(['items.addons', 'branch'])->where('reference', $this->reference)->firstOrFail();
    }

    /**
     * The steps of the tracker and how far the order is.
     *
     * @return array{steps: list<string>, at: int}
     */
    public function progress(Order $order): array
    {
        $last = $order->type === OrderType::Delivery ? __('On the way') : ($order->type === OrderType::DineIn ? __('Served') : __('Ready'));
        $at = match ($order->status) {
            OrderStatus::AwaitingPayment, OrderStatus::New => 0,
            OrderStatus::Accepted, OrderStatus::Preparing => 1,
            OrderStatus::Ready, OrderStatus::OutForDelivery => 2,
            OrderStatus::Completed => 3,
            OrderStatus::Cancelled => -1,
        };

        return ['steps' => [__('Received'), __('Preparing'), $last, __('Done')], 'at' => $at];
    }

    /** When it should be ready: the kitchen's estimate, the chosen time, or placed + preparation minutes. */
    public function eta(Order $order): ?CarbonImmutable
    {
        if ($order->status->isFinal()) {
            return null;
        }
        $prep = (int) (app(Website::class)->setting('pickup_minutes', app(Website::class)->site()) ?? 20);

        return $order->estimated_ready_at ?? $order->scheduled_for ?? $order->placed_at?->addMinutes($prep);
    }

    public function mine(Order $order): bool
    {
        $customer = auth('customer')->user();

        return in_array($order->reference, (array) session('site.orders', []), true)
            || ($customer instanceof Customer && $order->customer_id === $customer->id);
    }

    public function render(): View
    {
        return view('livewire.site.order-status-page')
            ->layoutData(['fullTitle' => __('Your order | :name', ['name' => (string) tenant()?->getAttribute('name')])]);
    }
}
