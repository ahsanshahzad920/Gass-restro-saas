<?php

declare(strict_types=1);

namespace App\Livewire\Site;

use App\Actions\Orders\PlaceOrder;
use App\Enums\DiningTableStatus;
use App\Enums\OrderChannel;
use App\Enums\OrderType;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\DiningTable;
use App\Models\Membership;
use App\Models\OpeningHour;
use App\Models\Order;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Branches\BusinessDay;
use App\Support\Growth\GiftCards;
use App\Support\Growth\Pricing;
use App\Support\Modules\TenantModules;
use App\Support\Notifications\NotificationHub;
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
 * Payment is at the counter or the table: online card payment for restaurants is not connected yet.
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

    public function mount(): void
    {
        $this->table ??= is_string(session('table_token')) ? session('table_token') : null;
        if ($this->table !== null && $this->diningTable() === null) {
            $this->table = null;
        }
        $this->cart = app(SiteCart::class)->lines();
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

        return app(Pricing::class)->discounts($this->branch(), $this->type(), $basket, $this->customer(), $voucher);
    }

    public function discount(): int
    {
        return min($this->subtotal(), (int) array_sum(array_map(fn ($d): int => (int) ($d['amount_minor'] ?? 0), $this->discounts())));
    }

    /** Estimate before tax; the placed order's total (tax included) is what the tracker shows. */
    public function total(): int
    {
        return $this->subtotal() - $this->discount() + $this->tip();
    }

    private function type(): OrderType
    {
        return $this->diningTable() !== null ? OrderType::DineIn : OrderType::Pickup;
    }

    /**
     * Pickup times for later today, every 15 minutes inside today's opening hours, from now + preparation time.
     *
     * @return Collection<string, string> "18:30" => "6:30 pm"
     */
    public function slots(): Collection
    {
        $branch = $this->branch();
        $tz = BusinessDay::timezone($branch);
        $prep = (int) (app(Website::class)->setting('pickup_minutes', app(Website::class)->site()) ?? 20);
        $now = CarbonImmutable::now($tz);
        $from = $now->addMinutes($prep + 15 - ($now->minute + $prep) % 15)->second(0);
        $slots = collect();
        foreach (OpeningHour::query()->where('branch_id', $branch->id)->where('weekday', $now->isoWeekday())->orderBy('opens_at')->get() as $hour) {
            $open = $now->setTimeFromTimeString(substr((string) $hour->opens_at, 0, 5));
            $close = $now->setTimeFromTimeString(substr((string) $hour->closes_at, 0, 5));
            $close = $close->lessThanOrEqualTo($open) ? $now->endOfDay() : $close;
            for ($t = $from->greaterThan($open) ? $from : $open->addMinutes($prep); $t->lessThan($close) && $slots->count() < 48; $t = $t->addMinutes(15)) {
                $slots->put($t->format('H:i'), $t->format(app()->getLocale() === 'en' ? 'g:i a' : 'H:i'));
            }
        }

        return $slots;
    }

    public function place(): void
    {
        $table = $this->diningTable();
        $slots = $this->slots();
        $this->validate([
            'name' => [$table ? 'nullable' : 'required', 'string', 'max:80'],
            'phone' => [$table ? 'nullable' : 'required', 'string', 'max:32', 'regex:/^[0-9+()\s.-]{6,32}$/'],
            'email' => ['nullable', 'email', 'max:120'],
            'notes' => ['nullable', 'string', 'max:200'],
            'when' => ['required', 'string', 'in:asap,'.$slots->keys()->implode(',')],
        ], ['phone.regex' => __('Please enter a valid phone number.'), 'when.in' => __('Please choose a time from the list.')]);

        if ($this->cart === []) {
            throw ValidationException::withMessages(['cart' => __('Your order is empty. Add a dish to get started.')]);
        }

        $key = 'online-order:'.tenant()?->getTenantKey().':'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 6)) {
            throw ValidationException::withMessages(['cart' => __('Too many orders from this device. Please ask a member of staff.')]);
        }
        RateLimiter::hit($key, 600);

        $scheduled = $this->when === 'asap' ? null
            : CarbonImmutable::now(BusinessDay::timezone($this->branch()))->setTimeFromTimeString($this->when)->utc();

        $order = app(PlaceOrder::class)->handle($this->branch(), $this->type(), $table ? OrderChannel::TableQr : OrderChannel::Website,
            array_map(fn ($l) => ['menu_item_id' => $l['item'], 'variation_id' => $l['variation'], 'quantity' => $l['quantity'], 'addons' => $l['addons'], 'notes' => ($l['note'] ?? '') !== '' ? $l['note'] : null], $this->cart),
            [
                'table_id' => $table?->id, 'customer_name' => trim($this->name) ?: null, 'customer_phone' => trim($this->phone) ?: null, 'customer_email' => trim($this->email) ?: null,
                'notes' => trim($this->notes) ?: null, 'discounts' => $this->discounts(), 'tip_minor' => $this->tip(), 'scheduled_for' => $scheduled,
                'idempotency_key' => 'web-'.Str::uuid()->toString(), 'customer_id' => $this->customer()?->id,
            ]);

        $table?->forceFill(['status' => DiningTableStatus::Occupied])->save();
        if ($this->growthOn() && trim($this->code) !== '' && app(Pricing::class)->isGiftCard($this->code)) {
            app(GiftCards::class)->pay($this->code, $order);
        }
        $this->notifyStaff($order);

        // "Order your usual again" on the fast-food theme: item ids and quantities only, for 90 days.
        Cookie::queue('site_usual', (string) json_encode(array_map(fn ($l) => [$l['item'], $l['quantity']], array_slice($this->cart, 0, 10))), 60 * 24 * 90);
        session()->push('site.orders', $order->reference);
        $this->cart = [];
        $this->redirectRoute('tenant.site.order', ['reference' => $order->reference]);
    }

    private function notifyStaff(Order $order): void
    {
        $users = User::query()->whereIn('id', Membership::query()->where('status', 'active')->select('user_id'))->get()
            ->filter(fn ($u) => $u->can('orders.viewAny'));
        app(NotificationHub::class)->send($users, 'orders.new_online', __('New order #:n', ['n' => $order->daily_number]),
            $order->table_name ? __('Table :name ordered online.', ['name' => $order->table_name]) : __(':name ordered for pickup.', ['name' => $order->customer_name]));
    }

    public function render(): View
    {
        return view('livewire.site.checkout-page', ['diningTable' => $this->diningTable()])
            ->layoutData(['fullTitle' => __('Checkout | :name', ['name' => (string) tenant()?->getAttribute('name')]), 'canonical' => route('tenant.site.checkout')]);
    }
}
