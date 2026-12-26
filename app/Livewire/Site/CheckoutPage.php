<?php

declare(strict_types=1);

namespace App\Livewire\Site;

use App\Actions\Orders\ChangeOrderStatus;
use App\Actions\Orders\PlaceOrder;
use App\Actions\Orders\TakePayment;
use App\Enums\DiningTableStatus;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentGateway as Key;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\DiningTable;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\Tenant;
use App\Support\Branches\BusinessDay;
use App\Support\Delivery\UberDirect;
use App\Support\Growth\GiftCards;
use App\Support\Growth\Pricing;
use App\Support\Modules\TenantModules;
use App\Support\Money\MoneyFormat;
use App\Support\Payments\PaymentException;
use App\Support\Payments\RestaurantPayments;
use App\Support\Settings\TenantSettings;
use App\Support\Tax\TaxEngine;
use App\Support\Tax\TaxLine;
use App\Support\Website\Hours;
use App\Support\Website\SiteCart;
use App\Support\Website\Website;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * /checkout: how and when, your details, payment, and the order summary. The cart is the website's
 * session cart (filled on /menu). Placing the order leads to /order/{reference}, the live tracker.
 * Payment: the restaurant's own Stripe (card, Apple Pay, Google Pay) or PayPal, or at pickup / the table.
 */
#[Layout('components.layouts.site')]
class CheckoutPage extends Component
{
    /** Table QR token (from /t/{token} or ?table=): the order goes to that table. */
    #[Url]
    public ?string $table = null;

    /** @var list<array<string, mixed>> */
    public array $cart = [];

    /** 'asap' or a time today ("18:30") within opening hours. */
    public string $when = 'asap';

    public string $name = '';

    public string $phone = '';

    public string $email = '';

    public string $notes = '';

    public string $code = '';

    public int $tipPercent = 0;

    /** How to pay: stripe (card, Apple Pay, Google Pay), paypal or counter (at pickup / at the table). */
    public string $pay = '';

    /** The order waiting for its online payment, and the Stripe client secret for the Payment Element. */
    #[Url(as: 'order')]
    public ?string $payingOrder = null;

    public ?string $clientSecret = null;

    /** pickup or delivery (Uber Direct). */
    public string $mode = 'pickup';

    /** @var array{street: string, street2: string, city: string, state: string, postcode: string, instructions: string} */
    public array $address = ['street' => '', 'street2' => '', 'city' => '', 'state' => '', 'postcode' => '', 'instructions' => ''];

    /** @var array<string, mixed>|null Uber quote: id, fee (customer's part), uber_fee, minutes, eta, expires, for */
    public ?array $quote = null;

    public function mount(): void
    {
        $this->table ??= is_string(session('table_token')) ? session('table_token') : null;
        if ($this->table !== null && $this->diningTable() === null) {
            $this->table = null;
        }
        $this->cart = app(SiteCart::class)->lines();
        $this->pay = $this->methods()[0] ?? '';
        $this->pickWhen();
        // Back from the tracker's "Pay now": continue the card payment of an order that waits for it.
        $resume = $this->payingOrder !== null ? $this->resumable($this->payingOrder) : null;
        $this->payingOrder = $resume?->reference;
        if ($resume !== null && $resume->payment_gateway === Key::Stripe && $resume->payment_reference !== null) {
            try {
                $this->clientSecret = (string) (app(RestaurantPayments::class)->stripe()->intent($resume->payment_reference)['client_secret'] ?? '') ?: null;
                $this->pay = 'stripe';
            } catch (PaymentException) {
                $this->clientSecret = null;
            }
        }
        $customer = $this->customer();
        if ($customer === null) {
            // "Sign in to collect points" comes back here.
            session()->put('url.intended', route('tenant.site.checkout', array_filter(['table' => $this->table])));
        } else {
            $this->name = (string) $customer->name;
            $this->phone = (string) ($customer->phone ?? '');
            $this->email = (string) ($customer->email ?? '');
        }
    }

    public function dehydrate(): void
    {
        app(SiteCart::class)->put($this->cart);
    }

    public function diningTable(): ?DiningTable
    {
        return $this->table === null ? null : DiningTable::query()->with('branch')->where('qr_token', $this->table)->where('is_active', true)->first();
    }

    public function branch(): Branch
    {
        return $this->diningTable()->branch ?? Branch::query()->where('is_default', true)->firstOrFail();
    }

    public function customer(): ?Customer
    {
        $customer = auth('customer')->user();

        return $customer instanceof Customer ? $customer : null;
    }

    public function changeQuantity(int $index, int $delta): void
    {
        if (! isset($this->cart[$index])) {
            return;
        }
        $quantity = (int) $this->cart[$index]['quantity'] + ($delta < 0 ? -1 : 1);
        $quantity < 1 ? $this->remove($index) : $this->cart[$index]['quantity'] = min(20, $quantity);
    }

    public function remove(int $index): void
    {
        unset($this->cart[$index]);
        $this->cart = array_values($this->cart);
    }

    public function subtotal(): int
    {
        return (int) array_sum(array_map(fn ($l): int => (int) $l['unit'] * (int) $l['quantity'], $this->cart));
    }

    public function tip(): int
    {
        return app(Website::class)->tipsOn() ? intdiv($this->subtotal() * max(0, min(30, $this->tipPercent)), 100) : 0;
    }

    public function growthOn(): bool
    {
        $tenant = tenant();

        return $tenant instanceof Tenant && app(TenantModules::class)->enabled($tenant, 'growth');
    }

    /** @return list<array<string, mixed>> vouchers and automatic discounts */
    public function discounts(): array
    {
        if (! $this->growthOn() || $this->cart === []) {
            return [];
        }
        $code = trim($this->code);
        $voucher = $code !== '' && ! app(Pricing::class)->isGiftCard($code) ? $code : null;
        $basket = array_map(fn ($l) => ['menu_item_id' => $l['item'], 'quantity' => $l['quantity'], 'unit' => $l['unit']], $this->cart);

        return app(Pricing::class)->discounts($this->branch(), $this->type(), $basket, $this->customer(), $voucher, at: $this->fulfilmentTime());
    }

    /** When the order is for: the chosen pickup/scheduled time, or now for ASAP. Drives time-based offers. */
    private function fulfilmentTime(): CarbonImmutable
    {
        $tz = BusinessDay::timezone($this->branch());
        if ($this->when === 'asap' || $this->when === '') {
            return CarbonImmutable::now($tz);
        }

        return CarbonImmutable::createFromFormat('Y-m-d H:i', $this->when, $tz) ?: CarbonImmutable::now($tz);
    }

    public function discount(): int
    {
        return min($this->subtotal(), (int) array_sum(array_map(fn ($d): int => (int) ($d['amount_minor'] ?? 0), $this->discounts())));
    }

    /**
     * Estimated tax for the summary, worked out the same way the placed order will be (BUG-10):
     * each dish's own rate, the discount shared across lines, inclusive or added per the tenant setting.
     *
     * @return array{inclusive: bool, tax: int}
     */
    public function taxEstimate(): array
    {
        $settings = app(TenantSettings::class);
        $inclusive = (bool) $settings->get('taxes.inclusive');
        if ($this->cart === []) {
            return ['inclusive' => $inclusive, 'tax' => 0];
        }

        $items = MenuItem::query()->with('tax')->whereKey(array_column($this->cart, 'item'))->get()->keyBy('id');
        $subtotal = $this->subtotal();
        $discount = $this->discount();
        $lines = [];
        $allocated = 0;
        $last = array_key_last($this->cart);
        foreach ($this->cart as $i => $l) {
            $lineTotal = (int) $l['unit'] * (int) $l['quantity'];
            $share = $i === $last ? $discount - $allocated : ($subtotal > 0 ? intdiv($lineTotal * $discount, $subtotal) : 0);
            $allocated += $share;
            $tax = $items->get($l['item'])?->tax;
            $rates = $tax && $tax->is_active ? [$tax->id => TaxEngine::rate((string) $tax->rate)] : [];
            $lines[] = new TaxLine((string) $i, max(0, $lineTotal - $share), $rates);
        }

        return ['inclusive' => $inclusive, 'tax' => app(TaxEngine::class)->calculate($lines, $inclusive, (string) $settings->get('taxes.rounding'))->tax()];
    }

    /** The order total shown in the summary. Added tax is included here; tax-inclusive prices already hold it. */
    public function total(): int
    {
        $tax = $this->taxEstimate();

        return $this->subtotal() - $this->discount() + ($tax['inclusive'] ? 0 : $tax['tax']) + $this->tip() + $this->deliveryFee();
    }

    private function type(): OrderType
    {
        return $this->diningTable() !== null ? OrderType::DineIn : ($this->mode === 'delivery' ? OrderType::Delivery : OrderType::Pickup);
    }

    /** Delivery by Uber Direct: offered only when connected, the branch has an address and online payment is set up. */
    public function deliveryAvailable(): bool
    {
        return $this->diningTable() === null && $this->openNow() && app(UberDirect::class)->unavailableReason($this->branch()) === null;
    }

    public function deliveryFee(): int
    {
        return $this->mode === 'delivery' && $this->quote !== null ? (int) $this->quote['fee'] : 0;
    }

    public function updatedMode(): void
    {
        $this->mode = $this->mode === 'delivery' && $this->deliveryAvailable() ? 'delivery' : 'pickup';
        $this->quote = null;
        $this->when = 'asap';
        $this->pickWhen();
        if (! in_array($this->pay, $this->methods(), true)) {
            $this->pay = $this->methods()[0] ?? '';
        }
    }

    public function updatedAddress(): void
    {
        $this->quote = null;
    }

    /** "Check delivery price": Uber's fee (the customer's part) and ETA for this address. */
    public function getQuote(): void
    {
        $this->validate([
            'address.street' => ['required', 'string', 'max:120'], 'address.street2' => ['nullable', 'string', 'max:120'],
            'address.city' => ['required', 'string', 'max:80'], 'address.state' => ['nullable', 'string', 'max:40'],
            'address.postcode' => ['required', 'string', 'max:12'], 'address.instructions' => ['nullable', 'string', 'max:200'],
        ], attributes: ['address.street' => __('street address'), 'address.city' => __('suburb or city'), 'address.postcode' => __('postcode')]);
        $integration = app(UberDirect::class)->integration($this->branch());
        $minimum = $integration !== null ? app(UberDirect::class)->minimumOrder($integration) : 0;
        if ($minimum > 0 && $this->subtotal() < $minimum) {
            throw ValidationException::withMessages(['address' => __('Delivery starts from :amount. Add a little more or choose pickup.', ['amount' => MoneyFormat::for(tenant())->format($minimum)])]);
        }
        $quote = app(UberDirect::class)->quote($this->branch(), $this->address + ['country' => (string) (tenant()?->getAttribute('country_code') ?: 'AU')], $this->subtotal());
        $this->quote = $quote + ['for' => md5((string) json_encode($this->address))];
    }

    /** The quote still matches the address and has not expired (Uber quotes last a few minutes). */
    private function quoteValid(): bool
    {
        return $this->quote !== null && $this->quote['for'] === md5((string) json_encode($this->address))
            && ($this->quote['expires'] === null || CarbonImmutable::parse((string) $this->quote['expires'])->isFuture());
    }

    /** Open now (or no hours set): "As soon as possible" is offered only then. */
    public function openNow(): bool
    {
        return Hours::openNow($this->branch());
    }

    /**
     * Pickup times every 15 minutes, from now + preparation time, on the first opening period that is
     * still ahead (tonight's late hours count as today). Closed now: the next opening day's times.
     *
     * @return Collection<string, string> "2026-12-08 18:30" => "6:30 pm" (another day: "Tue 6:30 pm")
     */
    public function slots(): Collection
    {
        $branch = $this->branch();
        $week = Hours::week($branch);
        if ($week->isEmpty()) {
            return collect();
        }
        $tz = BusinessDay::timezone($branch);
        $prep = (int) (app(Website::class)->setting('pickup_minutes', app(Website::class)->site()) ?? 20);
        $now = CarbonImmutable::now($tz);
        $from = $now->addMinutes($prep + 15 - ($now->minute + $prep) % 15)->second(0);
        $time = app()->getLocale() === 'en' ? 'g:i a' : 'H:i';

        // From yesterday (its hours may run past midnight) to a week ahead; the first period with times left wins.
        for ($d = -1; $d < 8; $d++) {
            $day = $now->startOfDay()->addDays($d);
            $slots = collect();
            foreach ($week->get($day->isoWeekday(), collect()) as $hour) {
                $open = $day->setTimeFromTimeString(substr($hour->opens_at, 0, 5));
                $close = $day->setTimeFromTimeString(substr($hour->closes_at, 0, 5));
                $close = $close->lessThanOrEqualTo($open) ? $close->addDay() : $close;
                for ($t = $from->greaterThan($open) ? $from : $open->addMinutes($prep); $t->lessThan($close) && $slots->count() < 64; $t = $t->addMinutes(15)) {
                    $slots->put($t->format('Y-m-d H:i'), $t->isSameDay($now) ? $t->format($time) : $t->isoFormat('ddd').' '.$t->format($time));
                }
            }
            if ($slots->isNotEmpty()) {
                return $slots->sortKeys();
            }
        }

        return collect();
    }

    /** Closed now: the first time slot replaces "As soon as possible". */
    private function pickWhen(): void
    {
        if ($this->when === 'asap' && ! $this->openNow()) {
            $this->when = (string) ($this->slots()->keys()->first() ?? 'asap');
        }
    }

    /** Validates the form and creates the order. Online payments start "Awaiting payment" (not on the KDS). */
    private function createOrder(?Key $online): Order
    {
        $table = $this->diningTable();
        $slots = $this->slots();
        $this->validate([
            'name' => [$table ? 'nullable' : 'required', 'string', 'max:80'],
            'phone' => [$table ? 'nullable' : 'required', 'string', 'max:32', 'regex:/^[0-9+()\s.-]{6,32}$/'],
            'email' => ['nullable', 'email', 'max:120'],
            'notes' => ['nullable', 'string', 'max:200'],
            'when' => ['required', 'string', 'in:'.($this->openNow() ? 'asap,' : '').$slots->keys()->implode(',')],
            'pay' => ['required', 'in:'.implode(',', $this->methods())],
        ], ['phone.regex' => __('Please enter a valid phone number.'), 'when.in' => __('Please choose a time from the list.'), 'pay.*' => __('Please choose how to pay.')]);

        if ($this->cart === []) {
            throw ValidationException::withMessages(['cart' => __('Your order is empty. Add a dish to get started.')]);
        }
        if ($this->mode === 'delivery') {
            if (! $this->deliveryAvailable()) {
                throw ValidationException::withMessages(['address' => __('Delivery is not available right now. Please choose pickup.')]);
            }
            if (! $this->quoteValid()) {
                $old = $this->quote['fee'] ?? null;
                $this->getQuote();
                if ($old !== null && $old !== $this->quote['fee']) {
                    throw ValidationException::withMessages(['address' => __('The delivery price changed to :fee. Please check and place the order again.', ['fee' => MoneyFormat::for(tenant())->format((int) $this->quote['fee'])])]);
                }
            }
        }

        $key = 'online-order:'.tenant()?->getTenantKey().':'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 6)) {
            throw ValidationException::withMessages(['cart' => __('Too many orders from this device. Please ask a member of staff.')]);
        }
        RateLimiter::hit($key, 600);

        $scheduled = $this->when === 'asap' ? null
            : CarbonImmutable::createFromFormat('Y-m-d H:i', $this->when, BusinessDay::timezone($this->branch()))->utc();

        $order = app(PlaceOrder::class)->handle($this->branch(), $this->type(), $table ? OrderChannel::TableQr : OrderChannel::Website,
            array_map(fn ($l) => ['menu_item_id' => $l['item'], 'variation_id' => $l['variation'], 'quantity' => $l['quantity'], 'addons' => $l['addons'], 'notes' => ($l['note'] ?? '') !== '' ? $l['note'] : null], $this->cart),
            [
                'table_id' => $table?->id, 'customer_name' => trim($this->name) ?: null, 'customer_phone' => trim($this->phone) ?: null, 'customer_email' => trim($this->email) ?: null,
                'notes' => trim($this->notes) ?: null, 'discounts' => $this->discounts(), 'tip_minor' => $this->tip(), 'scheduled_for' => $scheduled,
                'idempotency_key' => 'web-'.Str::uuid()->toString(), 'customer_id' => $this->customer()?->id,
                'status' => $online !== null ? OrderStatus::AwaitingPayment : OrderStatus::New,
                'delivery_fee_minor' => $this->deliveryFee(),
                'delivery_address' => $this->mode === 'delivery' ? [...$this->address, 'country' => (string) (tenant()?->getAttribute('country_code') ?: 'AU'), 'quote_id' => $this->quote['id'] ?? null] : null,
            ]);
        if ($online !== null) {
            $order->forceFill(['payment_gateway' => $online])->save();
        }

        $table?->forceFill(['status' => DiningTableStatus::Occupied])->save();
        if ($this->growthOn() && trim($this->code) !== '' && app(Pricing::class)->isGiftCard($this->code)) {
            app(GiftCards::class)->pay($this->code, $order);
        }

        // "Order your usual again" on the fast-food theme: item ids and quantities only, for 90 days.
        Cookie::queue('site_usual', (string) json_encode(array_map(fn ($l) => [$l['item'], $l['quantity']], array_slice($this->cart, 0, 10))), 60 * 24 * 90);
        session()->push('site.orders', $order->reference);
        $this->cart = [];

        return $order;
    }

    /** What is left to pay online (a gift card may already cover part). */
    private function due(Order $order): int
    {
        return max(0, $order->total_minor - app(TakePayment::class)->paid($order));
    }

    /** The "Place order" button: pay at pickup → tracker; card → the Stripe payment step on this page. */
    public function place(): void
    {
        try {
            $payments = app(RestaurantPayments::class);
            $order = $this->createOrder($this->pay === 'stripe' ? Key::Stripe : null);

            if ($this->pay !== 'stripe' || $this->due($order) === 0) {
                if ($order->status === OrderStatus::AwaitingPayment) {
                    app(ChangeOrderStatus::class)->handle($order, OrderStatus::New, null, __('Paid'));
                }
                $payments->notifyStaff($order);
                $this->redirectRoute('tenant.site.order', ['reference' => $order->reference]);

                return;
            }
            $this->startStripe($order);
        } catch (ValidationException $e) {
            // The first invalid field is often off-screen (the button is at the bottom): tell the page to
            // scroll to and focus it (BUG-07).
            $this->dispatch('checkout-invalid');

            throw $e;
        }
    }

    private function startStripe(Order $order): void
    {
        try {
            $intent = app(RestaurantPayments::class)->stripe()->createIntent($this->due($order), $order->currency_code,
                ['order' => $order->reference, 'restaurant' => (string) tenant()?->getAttribute('ulid')], 'pi-'.$order->reference);
        } catch (PaymentException $e) {
            report($e);
            $this->payingOrder = $order->reference;
            throw ValidationException::withMessages(['pay' => __('Card payments are not available right now. Please try again or pay at pickup.')]);
        }
        $order->forceFill(['payment_reference' => $intent['id']])->save();
        $this->payingOrder = $order->reference;
        $this->clientSecret = $intent['client_secret'];
    }

    /** PayPal button "createOrder": places our order (awaiting payment) and a PayPal order for it. */
    public function paypalStart(): ?string
    {
        $order = $this->payingOrder !== null ? $this->resumable($this->payingOrder) : null;
        $order ??= $this->createOrder(Key::PayPal);
        $this->payingOrder = $order->reference;
        try {
            $payments = app(RestaurantPayments::class);
            $id = $payments->paypal()->createOrder($this->due($order), $order->currency_code, $payments->decimals($order->currency_code), $order->reference);
        } catch (PaymentException $e) {
            report($e);
            $this->addError('pay', __('PayPal is not available right now. Please try again or pay at pickup.'));

            return null;
        }
        $order->forceFill(['payment_gateway' => Key::PayPal, 'payment_reference' => $id])->save();

        return $id;
    }

    /** PayPal "onApprove": capture on our server; the order is paid only when PayPal says COMPLETED. */
    public function paypalCapture(string $paypalOrderId): void
    {
        $order = $this->payingOrder !== null ? $this->resumable($this->payingOrder) : null;
        if ($order === null || $order->payment_reference !== $paypalOrderId) {
            $this->addError('pay', __('We could not find this payment. Please try again.'));

            return;
        }
        $payments = app(RestaurantPayments::class);
        try {
            $capture = $payments->paypal()->capture($paypalOrderId);
        } catch (PaymentException $e) {
            report($e);
            $this->addError('pay', __('PayPal did not take the payment. Please try again or choose another way to pay.'));

            return;
        }
        if ($capture['status'] !== 'COMPLETED' || $capture['capture_id'] === null) {
            $this->addError('pay', __('PayPal did not take the payment. Please try again or choose another way to pay.'));

            return;
        }
        $payments->markPaid($order, Key::PayPal, $capture['capture_id'], (int) round((float) $capture['amount'] * 10 ** $payments->decimals($order->currency_code)));
        $this->redirectRoute('tenant.site.order', ['reference' => $order->reference]);
    }

    /** An order of this browser that still waits for its online payment. */
    private function resumable(string $reference): ?Order
    {
        if (! in_array($reference, (array) session('site.orders', []), true)) {
            return null;
        }

        return Order::query()->where('reference', $reference)->where('status', OrderStatus::AwaitingPayment)->first();
    }

    /** @return list<string> how this restaurant takes payment: stripe, paypal, counter */
    public function methods(): array
    {
        $payments = app(RestaurantPayments::class);

        return [...$payments->onlineMethods(), ...($payments->payAtCounter() && $this->mode !== 'delivery' ? ['counter'] : [])];
    }

    public function render(): View
    {
        return view('livewire.site.checkout-page', ['diningTable' => $this->diningTable()])
            ->layoutData(['fullTitle' => __('Checkout | :name', ['name' => (string) tenant()?->getAttribute('name')]), 'canonical' => route('tenant.site.checkout')]);
    }
}
