<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Pages;

use App\Actions\Orders\PlaceOrder;
use App\Actions\Orders\TakePayment;
use App\Actions\Pos\RegisterSessions;
use App\Actions\Staff\PosPin;
use App\Enums\DiningTableStatus;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentStatus;
use App\Filament\Restaurant\Concerns\Money;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\Branch;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\DiningTable;
use App\Models\LoyaltyReward;
use App\Models\Membership;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\PosSession;
use App\Models\Register;
use App\Models\User;
use App\Support\Growth\GiftCards;
use App\Support\Growth\Pricing;
use App\Support\Settings\TenantSettings;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * The till. Staff tap their tile and enter their PIN (the W1 lock applies), build an order,
 * send it to the kitchen and take one or more payments. Prices are always worked out by PlaceOrder.
 */
class Pos extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'lucide-calculator';

    protected static string|UnitEnum|null $navigationGroup = 'POS';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'pos';

    protected string $view = 'filament.restaurant.pos';

    protected Width|string|null $maxContentWidth = Width::Full;

    public ?int $registerId = null;

    public ?int $pinUserId = null;

    public string $pin = '';

    public ?int $categoryId = null;

    public string $search = '';

    /** @var list<array{item: int, name: string, variation: ?int, addons: array<int, int>, quantity: int, unit: int, notes: string}> */
    public array $cart = [];

    public string $orderType = 'dine_in';

    public ?int $tableId = null;

    public string $customerName = '';

    public string $code = '';

    public ?int $customerId = null;

    public string $customerSearch = '';

    public string $newPhone = '';

    public ?int $manualDiscountId = null;

    public ?int $rewardId = null;

    public string $giftCode = '';

    public ?int $editingItem = null;

    public ?int $editingVariation = null;

    /** @var array<int, bool|int> */
    public array $editingAddons = [];

    public ?int $orderId = null;

    public string $payMethod = 'card';

    public ?string $payAmount = null;

    public ?string $float = '200';

    public static function getNavigationLabel(): string
    {
        return __('POS');
    }

    public function getTitle(): string
    {
        return __('Point of sale');
    }

    public static function canAccess(): bool
    {
        return RestaurantResource::moduleOn('pos') && (auth()->user()?->can('pos.use') ?? false);
    }

    public function mount(): void
    {
        $stored = session($this->key('register'));
        $this->registerId = Register::query()->where('is_active', true)->whereKey($stored)->value('id')
            ?? Register::query()->where('is_active', true)->orderBy('id')->value('id');
    }

    private function key(string $name): string
    {
        return 'pos.'.tenant()?->getTenantKey().'.'.$name;
    }

    public function register(): ?Register
    {
        return $this->registerId === null ? null : Register::query()->with('branch')->find($this->registerId);
    }

    public function branch(): ?Branch
    {
        return $this->register()?->branch;
    }

    public function posSession(): ?PosSession
    {
        return $this->register()?->openSession();
    }

    /** The person working the till: their PIN sign-in, or the signed-in user when PINs are off. */
    public function operator(): ?User
    {
        $branch = $this->branch();
        $needsPin = $branch === null || (bool) app(TenantSettings::class)->get('pos.require_pin', $branch);

        if (! $needsPin) {
            return auth()->user();
        }

        $id = session($this->key('operator'));

        return $id === null ? null : User::query()->whereIn('id', Membership::query()->where('status', 'active')->select('user_id'))->find($id);
    }

    /** @return Collection<int, User> */
    public function staff(): Collection
    {
        return User::query()->whereIn('id', Membership::query()->where('status', 'active')->whereNotNull('pos_pin')->select('user_id'))->orderBy('name')->get();
    }

    public function updatedRegisterId(): void
    {
        session([$this->key('register') => $this->registerId]);
        $this->cart = [];
        $this->orderId = null;
    }

    public function pickStaff(int $userId): void
    {
        $this->pinUserId = $userId;
        $this->pin = '';
    }

    public function signIn(): void
    {
        $membership = Membership::query()->where('user_id', $this->pinUserId)->where('status', 'active')->firstOrFail();

        if (! app(PosPin::class)->check($membership, $this->pin)) {
            $this->pin = '';
            throw ValidationException::withMessages(['pin' => __('That PIN is not right.')]);
        }

        session([$this->key('operator') => $membership->user_id]);
        $this->pinUserId = null;
        $this->pin = '';
    }

    public function signOut(): void
    {
        session()->forget($this->key('operator'));
    }

    public function openRegister(): void
    {
        $register = $this->register() ?? abort(404);
        abort_unless(auth()->user()?->can('register.open'), 403);
        app(RegisterSessions::class)->open($register, Money::toMinor($this->float), $this->operator() ?? auth()->user());
    }

    /** @return Collection<int, MenuCategory> */
    public function categories(): Collection
    {
        $branch = $this->branch();

        return $branch === null ? collect() : Menu::openAt($branch, 'pos')->flatMap(fn (Menu $m) => $m->categories)->unique('id')->where('is_active', true)->values();
    }

    /** @return Collection<int, MenuItem> */
    public function products(): Collection
    {
        $branch = $this->branch();
        $categories = $this->categories()->pluck('id');

        return MenuItem::query()->with(['addonGroups.addons', 'variations', 'branches'])
            ->whereIn('menu_category_id', $this->categoryId ? [$this->categoryId] : $categories)
            ->where('is_active', true)
            ->when($this->search !== '', fn ($q) => $q->where('search_name', 'like', '%'.mb_strtolower($this->search).'%'))
            ->orderBy('sort')->limit(120)->get()
            ->filter(fn (MenuItem $i) => $i->branches->isEmpty() || $i->branches->contains('id', $branch?->id))->values();
    }

    /** @return Collection<int, DiningTable> */
    public function tables(): Collection
    {
        return DiningTable::query()->where('branch_id', $this->branch()?->id)->where('is_active', true)->orderBy('sort')->get();
    }

    public function add(int $itemId): void
    {
        $item = MenuItem::query()->with(['addonGroups', 'variations'])->findOrFail($itemId);

        if ($item->sold_out_until?->isFuture()) {
            Notification::make()->warning()->title(__(':item is sold out.', ['item' => $item->name]))->send();

            return;
        }

        if ($item->addonGroups->isNotEmpty() || $item->variations->where('is_active', true)->isNotEmpty()) {
            $this->editingItem = $item->id;
            $this->editingVariation = $item->variations->firstWhere('is_default', true)?->id;
            $this->editingAddons = [];

            return;
        }

        $this->push($item, null, []);
    }

    public function editing(): ?MenuItem
    {
        return $this->editingItem === null ? null : MenuItem::query()->with(['addonGroups.addons', 'variations'])->find($this->editingItem);
    }

    public function confirmItem(): void
    {
        $item = $this->editing() ?? abort(404);
        $addons = array_map(fn ($v) => $v === true ? 1 : (int) $v, array_filter($this->editingAddons));

        foreach ($item->addonGroups as $group) {
            $count = array_sum(array_intersect_key($addons, array_flip($group->addons->modelKeys())));
            if ($count < $group->min_select || $count > $group->max_select) {
                throw ValidationException::withMessages(['editingAddons' => __('Choose :min to :max for :group.', ['min' => $group->min_select, 'max' => $group->max_select, 'group' => $group->name])]);
            }
        }

        $this->push($item, $this->editingVariation, $addons);
        $this->editingItem = null;
    }

    /** @param array<int, int> $addons */
    private function push(MenuItem $item, ?int $variation, array $addons): void
    {
        $unit = $variation ? (int) $item->variations->firstWhere('id', $variation)?->price_minor : $item->price_minor;
        $unit += (int) $item->addonGroups->flatMap->addons->whereIn('id', array_keys($addons))->sum(fn ($a) => $a->price_minor * $addons[$a->id]);
        $this->cart[] = ['item' => $item->id, 'name' => $item->name, 'variation' => $variation, 'addons' => $addons, 'quantity' => 1, 'unit' => $unit, 'notes' => ''];
    }

    public function quantity(int $index, int $change): void
    {
        if (! isset($this->cart[$index])) {
            return;
        }

        $this->cart[$index]['quantity'] += $change;

        if ($this->cart[$index]['quantity'] < 1) {
            unset($this->cart[$index]);
            $this->cart = array_values($this->cart);
        }
    }

    public function cartTotal(): int
    {
        return array_sum(array_map(fn ($l) => $l['unit'] * $l['quantity'], $this->cart));
    }

    /**
     * Hook for discounts, vouchers and loyalty (Customers & Growth).
     *
     * @return list<array<string, mixed>>
     */
    public function discounts(): array
    {
        if (! RestaurantResource::moduleOn('growth') || $this->cart === []) {
            return [];
        }

        if ($this->manualDiscountId !== null && ! (auth()->user()?->can('pos.discount.override') ?? false)) {
            throw ValidationException::withMessages(['code' => __('You cannot give manual discounts.')]);
        }

        return app(Pricing::class)->discounts(
            $this->branch() ?? abort(404), OrderType::from($this->orderType),
            array_map(fn ($l) => ['menu_item_id' => $l['item'], 'quantity' => $l['quantity'], 'unit' => $l['unit']], $this->cart),
            $this->customer(), $this->code !== '' ? $this->code : null, $this->manualDiscountId, $this->rewardId,
        );
    }

    /** Discounts shown under the cart before sending; errors are shown, not thrown. */
    public function preview(): int
    {
        try {
            return array_sum(array_map(fn ($d) => (int) $d['amount_minor'], $this->discounts()));
        } catch (ValidationException) {
            return 0;
        }
    }

    public function customer(): ?Customer
    {
        return $this->customerId === null ? null : Customer::query()->find($this->customerId);
    }

    /** @return Collection<int, Customer> */
    public function customerMatches(): Collection
    {
        $q = trim($this->customerSearch);

        return mb_strlen($q) < 2 ? collect() : Customer::query()->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('phone', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%"))->limit(6)->get();
    }

    public function pickCustomer(int $id): void
    {
        $this->customerId = Customer::query()->findOrFail($id)->id;
        $this->customerSearch = '';
        $this->rewardId = null;
    }

    public function addCustomer(): void
    {
        $this->validate(['customerSearch' => ['required', 'string', 'max:120'], 'newPhone' => ['nullable', 'string', 'max:32']]);
        $customer = new Customer;
        $customer->forceFill(['name' => $this->customerSearch, 'phone' => $this->newPhone ?: null])->save();
        $this->pickCustomer($customer->id);
        $this->newPhone = '';
    }

    /** @return array<int, string> */
    public function manualDiscounts(): array
    {
        return RestaurantResource::moduleOn('growth') && (auth()->user()?->can('pos.discount.override') ?? false)
            ? Coupon::query()->where('kind', 'manual')->where('is_active', true)->pluck('name', 'id')->all() : [];
    }

    /** @return array<int, string> */
    public function rewards(): array
    {
        $customer = $this->customer();

        return $customer === null ? [] : LoyaltyReward::query()->where('is_active', true)->where('points_cost', '<=', (int) $customer->getAttribute('points_balance'))
            ->get()->mapWithKeys(fn (LoyaltyReward $r) => [$r->id => $r->name.' · '.$r->points_cost.' '.__('points')])->all();
    }

    public function send(): void
    {
        $operator = $this->operator() ?? throw ValidationException::withMessages(['pin' => __('Sign in with your PIN first.')]);
        $session = $this->posSession() ?? throw ValidationException::withMessages(['register' => __('Open the register first.')]);
        $type = OrderType::from($this->orderType);

        if ($type === OrderType::DineIn && $this->tableId === null) {
            throw ValidationException::withMessages(['tableId' => __('Choose a table.')]);
        }

        $order = app(PlaceOrder::class)->handle($this->branch() ?? abort(404), $type, OrderChannel::Pos, array_map(fn ($l) => [
            'menu_item_id' => $l['item'], 'variation_id' => $l['variation'], 'quantity' => $l['quantity'], 'addons' => $l['addons'], 'notes' => $l['notes'] ?: null,
        ], $this->cart), [
            'table_id' => $type === OrderType::DineIn ? $this->tableId : null, 'customer_name' => $this->customerName ?: $this->customer()?->name, 'customer_id' => $this->customerId,
            'pos_session_id' => $session->id, 'created_by_id' => $operator->id, 'discounts' => $this->discounts(),
            'idempotency_key' => 'pos-'.Str::uuid()->toString(),
        ]);

        if ($order->dining_table_id !== null) {
            DiningTable::query()->whereKey($order->dining_table_id)->update(['status' => DiningTableStatus::Occupied]);
        }

        $this->orderId = $order->id;
        $this->payAmount = number_format($order->total_minor / (10 ** Money::decimals()), Money::decimals(), '.', '');
        $this->cart = [];
        $this->code = '';
        $this->manualDiscountId = null;
        $this->rewardId = null;
        $this->customerId = null;
        Notification::make()->success()->title(__('Order #:n sent to the kitchen', ['n' => $order->daily_number]))->send();
    }

    public function order(): ?Order
    {
        return $this->orderId === null ? null : Order::query()->with(['items', 'payments'])->find($this->orderId);
    }

    /** @return Collection<int, Order> */
    public function openOrders(): Collection
    {
        return Order::query()->where('branch_id', $this->branch()?->id)->where('status', '!=', OrderStatus::Cancelled)
            ->where('payment_status', PaymentStatus::Pending)->where('placed_at', '>=', now()->subDay())->latest('placed_at')->limit(30)->get();
    }

    public function selectOrder(int $id): void
    {
        $order = Order::query()->findOrFail($id);
        $this->orderId = $order->id;
        $due = $order->total_minor - app(TakePayment::class)->paid($order);
        $this->payAmount = number_format($due / (10 ** Money::decimals()), Money::decimals(), '.', '');
    }

    public function pay(): void
    {
        $operator = $this->operator() ?? throw ValidationException::withMessages(['pin' => __('Sign in with your PIN first.')]);
        $order = $this->order() ?? throw ValidationException::withMessages(['payAmount' => __('Choose an order to pay.')]);
        $tendered = Money::toMinor($this->payAmount);

        $payment = $this->payMethod === 'gift_card'
            ? (app(GiftCards::class)->pay($this->giftCode, $order, $tendered, $operator) ?? throw ValidationException::withMessages(['amount' => __('Nothing is due.')]))
            : app(TakePayment::class)->pay($order, $this->payMethod, $tendered, $this->payMethod === 'cash' ? $tendered : null, by: $operator);
        $due = $order->total_minor - app(TakePayment::class)->paid($order);
        $change = $this->payMethod === 'cash' ? max(0, $tendered - $payment->amount_minor) : 0;

        if ($due <= 0) {
            Notification::make()->success()->title(__('Paid'))->body($change > 0 ? __('Change: :amount', ['amount' => Money::format($change)]) : null)->persistent()->send();
            $this->orderId = null;
            $this->payAmount = null;
        } else {
            $this->payAmount = number_format($due / (10 ** Money::decimals()), Money::decimals(), '.', '');
            Notification::make()->info()->title(__('Part paid. :amount still due.', ['amount' => Money::format($due)]))->send();
        }
    }

    /** @return array<int, string> */
    public function registerOptions(): array
    {
        return Register::query()->with('branch')->where('is_active', true)->get()->mapWithKeys(fn (Register $r) => [$r->id => $r->name.' · '.$r->branch?->name])->all();
    }
}
