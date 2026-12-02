<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Pages;

use App\Actions\Orders\ChangeOrderStatus;
use App\Actions\Orders\PlaceOrder;
use App\Actions\Orders\TakePayment;
use App\Actions\Pos\RegisterSessions;
use App\Actions\Staff\PosPin;
use App\Enums\DiningTableStatus;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentStatus;
use App\Enums\ReasonType;
use App\Filament\Restaurant\Concerns\Money;
use App\Filament\Restaurant\Resources\OrderResource;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\Branch;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\DiningArea;
use App\Models\DiningTable;
use App\Models\LoyaltyGift;
use App\Models\LoyaltyReward;
use App\Models\Membership;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\PosSession;
use App\Models\Reason;
use App\Models\Register;
use App\Models\TableMerge;
use App\Models\User;
use App\Support\Growth\GiftCards;
use App\Support\Growth\Loyalty;
use App\Support\Growth\Pricing;
use App\Support\Settings\TenantSettings;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * The till, full screen: menu | current order | tables and orders.
 * Staff tap their tile and enter their PIN (the W1 lock applies), build an order, send it to the
 * kitchen and take one or more payments. Every price is still worked out by PlaceOrder.
 */
class Pos extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'lucide-calculator';

    protected static string|UnitEnum|null $navigationGroup = 'Today';

    protected static ?int $navigationSort = 30;

    protected static ?string $slug = 'pos';

    /** No sidebar or top bar: the POS draws its own. */
    protected static string $layout = 'filament-panels::components.layout.base';

    protected string $view = 'filament.restaurant.pos';

    public ?int $registerId = null;

    public ?int $menuId = null;

    public ?int $pinUserId = null;

    public string $pin = '';

    public ?int $categoryId = null;

    public string $search = '';

    /** @var list<array{item: int, name: string, variation: ?int, addons: array<int, int>, options: list<string>, quantity: int, unit: int, notes: string}> */
    public array $cart = [];

    public string $orderType = 'dine_in';

    public ?int $tableId = null;

    public string $customerName = '';

    public int $guests = 0;

    public string $orderNote = '';

    public string $code = '';

    public ?int $customerId = null;

    public string $customerSearch = '';

    public string $newPhone = '';

    public ?int $manualDiscountId = null;

    public ?int $giftId = null;

    public ?int $redeemReward = null;

    public string $giftCode = '';

    public ?int $editingItem = null;

    public ?int $editingVariation = null;

    /** @var array<int, bool|int|string> */
    public array $editingAddons = [];

    public ?int $noteLine = null;

    public ?int $orderId = null;

    public string $payMethod = 'cash';

    public ?string $payAmount = null;

    public ?string $paidReference = null;

    public int $paidChange = 0;

    public string $rightTab = 'tables';

    public ?int $zoneId = null;

    public string $tableView = 'grid';

    public ?string $float = '200';

    public string $cashType = 'in';

    public ?string $cashAmount = null;

    public ?int $cashReason = null;

    public string $cashNote = '';

    public ?int $cancelReason = null;

    public ?int $waiterId = null;

    public ?string $pickupAt = null;

    /** @var list<int> Items chosen for "split by item" */
    public array $splitItems = [];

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

    // ---------------------------------------------------------------- register, staff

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
        $this->tableId = null;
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

    /** @return array<int, string> */
    public function registerOptions(): array
    {
        return Register::query()->with('branch')->where('is_active', true)->get()->mapWithKeys(fn (Register $r) => [$r->id => $r->name.' · '.$r->branch?->name])->all();
    }

    // ---------------------------------------------------------------- menu

    /** @return Collection<int, Menu> */
    public function menus(): Collection
    {
        $branch = $this->branch();

        return $branch === null ? collect() : Menu::openAt($branch, 'pos');
    }

    /** @return Collection<int, MenuCategory> */
    public function categories(): Collection
    {
        $menus = $this->menus();

        if ($this->menuId !== null) {
            $menus = $menus->where('id', $this->menuId);
        }

        return $menus->flatMap(fn (Menu $m) => $m->categories)->unique('id')->where('is_active', true)->values();
    }

    public function updatedMenuId(): void
    {
        $this->categoryId = null;
    }

    /** @return Collection<int, MenuItem> */
    public function products(): Collection
    {
        $branch = $this->branch();
        $categories = $this->categories()->pluck('id');

        return MenuItem::query()->with(['addonGroups.addons', 'variations', 'branches', 'media'])
            ->whereIn('menu_category_id', $this->categoryId ? [$this->categoryId] : $categories)
            ->where('is_active', true)
            ->when($this->search !== '', fn ($q) => $q->where('search_name', 'like', '%'.mb_strtolower($this->search).'%'))
            ->orderBy('sort')->limit(150)->get()
            ->filter(fn (MenuItem $i) => $i->branches->isEmpty() || $i->branches->contains('id', $branch?->id))->values();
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
            $this->editingVariation = $item->variations->firstWhere('is_default', true)->id ?? $item->variations->where('is_active', true)->first()?->id;
            $this->editingAddons = [];

            return;
        }

        $this->push($item, null, []);
    }

    public function editing(): ?MenuItem
    {
        return $this->editingItem === null ? null : MenuItem::query()->with(['addonGroups.addons', 'variations', 'media'])->find($this->editingItem);
    }

    public function confirmItem(): void
    {
        $item = $this->editing() ?? abort(404);
        $addons = [];

        foreach ($item->addonGroups as $group) {
            $chosen = $group->max_select === 1
                ? array_filter([(int) ($this->editingAddons['g'.$group->id] ?? 0)])
                : array_keys(array_filter(array_intersect_key($this->editingAddons, array_flip($group->addons->modelKeys()))));

            if (count($chosen) < $group->min_select || count($chosen) > $group->max_select) {
                throw ValidationException::withMessages(['editingAddons' => __('Choose :min to :max for :group.', ['min' => $group->min_select, 'max' => $group->max_select, 'group' => $group->name])]);
            }

            foreach ($chosen as $id) {
                $addons[(int) $id] = 1;
            }
        }

        $this->push($item, $this->editingVariation, $addons);
        $this->editingItem = null;
    }

    /** @param array<int, int> $addons */
    private function push(MenuItem $item, ?int $variation, array $addons): void
    {
        $chosen = $item->addonGroups->flatMap->addons->whereIn('id', array_keys($addons));
        $size = $variation ? $item->variations->firstWhere('id', $variation) : null;
        $unit = ($size->price_minor ?? $item->price_minor) + (int) $chosen->sum('price_minor');
        $options = array_values(array_filter([$size?->name, ...$chosen->pluck('name')->all()]));

        // Same dish with the same choices: one more on the existing line.
        foreach ($this->cart as $i => $line) {
            if ($line['item'] === $item->id && $line['variation'] === $variation && $line['addons'] === $addons && $line['notes'] === '') {
                $this->cart[$i]['quantity']++;

                return;
            }
        }

        $this->cart[] = ['item' => $item->id, 'name' => $item->name, 'variation' => $variation, 'addons' => $addons, 'options' => $options, 'quantity' => 1, 'unit' => $unit, 'notes' => ''];
    }

    public function quantity(int $index, int $change): void
    {
        if (! isset($this->cart[$index])) {
            return;
        }

        $this->cart[$index]['quantity'] += $change;

        if ($this->cart[$index]['quantity'] < 1) {
            $this->remove($index);
        }
    }

    public function remove(int $index): void
    {
        unset($this->cart[$index]);
        $this->cart = array_values($this->cart);
        $this->noteLine = null;
    }

    public function cartTotal(): int
    {
        return array_sum(array_map(fn ($l) => $l['unit'] * $l['quantity'], $this->cart));
    }

    // ---------------------------------------------------------------- customer and discounts

    /** @return list<array<string, mixed>> */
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
            $this->customer(), $this->code !== '' ? $this->code : null, $this->manualDiscountId, $this->giftId,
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

    /** Tax included in the estimate, from each dish's tax rate. */
    public function taxPreview(): int
    {
        if ($this->cart === [] || ! (bool) app(TenantSettings::class)->get('taxes.inclusive')) {
            return 0;
        }

        $rates = MenuItem::query()->with('tax')->whereKey(array_column($this->cart, 'item'))->get()->mapWithKeys(fn ($m) => [$m->id => (float) ($m->tax->rate ?? 0)]);
        $ratio = $this->cartTotal() > 0 ? ($this->cartTotal() - $this->preview()) / $this->cartTotal() : 1;

        return (int) round(array_sum(array_map(fn ($l) => $l['unit'] * $l['quantity'] * $ratio * ($rates[$l['item']] ?? 0) / (100 + ($rates[$l['item']] ?? 0)), $this->cart)));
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
        $this->giftId = null;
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

    /** @return array<int, string> Gifts this customer can use now. */
    public function gifts(): array
    {
        return $this->customerId === null ? [] : LoyaltyGift::query()->with('reward')->where('customer_id', $this->customerId)->where('status', 'available')
            ->where(fn ($q) => $q->whereNull('valid_until')->orWhere('valid_until', '>', now()))->get()
            ->mapWithKeys(fn (LoyaltyGift $g) => [$g->id => $g->reward?->name.($g->valid_until ? ' · '.__('until :date', ['date' => $g->valid_until->format('j M')]) : '')])->all();
    }

    /** Spend points on a reward now; it becomes a gift the customer can use on this order or later. */
    public function redeem(): void
    {
        $customer = $this->customer() ?? throw ValidationException::withMessages(['giftId' => __('Choose a customer first.')]);
        $gift = app(Loyalty::class)->redeemToGift($customer, LoyaltyReward::query()->findOrFail($this->redeemReward), $this->operator() ?? auth()->user());
        $this->redeemReward = null;
        if ($gift->status === 'available') {
            $this->giftId = $gift->id;
        }
        Notification::make()->success()->title(__('Reward redeemed'))->send();
    }

    /** @return array<int, string> */
    public function rewards(): array
    {
        $customer = $this->customer();

        return $customer === null ? [] : LoyaltyReward::query()->where('is_active', true)->where('points_cost', '<=', (int) $customer->getAttribute('points_balance'))
            ->get()->mapWithKeys(fn (LoyaltyReward $r) => [$r->id => $r->name.' · '.$r->points_cost.' '.__('points')])->all();
    }

    // ---------------------------------------------------------------- tables

    /** @return Collection<int, DiningArea> */
    public function zones(): Collection
    {
        return DiningArea::query()->with('floor')->where('branch_id', $this->branch()?->id)->orderBy('sort')->get();
    }

    /** @return Collection<int, DiningTable> */
    public function tables(): Collection
    {
        return DiningTable::query()->with('diningArea.floor')->where('branch_id', $this->branch()?->id)->where('is_active', true)
            ->when($this->zoneId, fn ($q) => $q->where('dining_area_id', $this->zoneId))->orderBy('sort')->get();
    }

    /** @return list<int> */
    public function mergedTableIds(): array
    {
        return TableMerge::query()->whereNull('ended_at')->where('branch_id', $this->branch()?->id)->get()->flatMap(fn ($m) => $m->table_ids)->map(fn ($id) => (int) $id)->all();
    }

    /** Free table: choose it for a dine-in order. Busy table: open its order. */
    public function tapTable(int $id): void
    {
        $table = DiningTable::query()->findOrFail($id);
        $open = Order::query()->where('dining_table_id', $table->id)->whereNotIn('status', [OrderStatus::Completed, OrderStatus::Cancelled])->latest('placed_at')->first();

        if ($open !== null && $this->cart === []) {
            $this->selectOrder($open->id);

            return;
        }

        $this->tableId = $table->id;
        $this->orderType = OrderType::DineIn->value;
        $this->dispatch('pos-show', tab: 'order');
    }

    public function selectedTable(): ?DiningTable
    {
        return $this->tableId === null ? null : DiningTable::query()->with('diningArea.floor')->find($this->tableId);
    }

    // ---------------------------------------------------------------- orders

    public function send(): ?Order
    {
        $operator = $this->operator() ?? throw ValidationException::withMessages(['pin' => __('Sign in with your PIN first.')]);
        $session = $this->posSession() ?? throw ValidationException::withMessages(['register' => __('Open the register first.')]);
        $type = OrderType::from($this->orderType);

        if ($this->cart === []) {
            return null;
        }

        // An order is open on screen: these dishes are a new round for it, with their own kitchen ticket.
        if (($loaded = $this->order()) !== null) {
            $order = app(PlaceOrder::class)->addItems($loaded, $this->lines(), $operator);
            $this->cart = [];
            $this->payAmount = $this->major($this->due($order));
            Notification::make()->success()->title(__('New items for #:n sent to the kitchen', ['n' => $order->daily_number]))->send();

            return $order;
        }

        if ($type === OrderType::DineIn && $this->tableId === null) {
            $this->dispatch('pos-show', tab: 'tables');
            throw ValidationException::withMessages(['tableId' => __('Choose a table.')]);
        }

        $order = app(PlaceOrder::class)->handle($this->branch() ?? abort(404), $type, OrderChannel::Pos, $this->lines(), [
            'waiter_id' => $this->waiterId, 'scheduled_for' => $type === OrderType::Collection && $this->pickupAt ? CarbonImmutable::parse($this->pickupAt, tenant()->timezone ?? 'UTC')->utc() : null,
            'table_id' => $type === OrderType::DineIn ? $this->tableId : null, 'customer_name' => $this->customerName ?: $this->customer()?->name, 'customer_id' => $this->customerId,
            'pos_session_id' => $session->id, 'created_by_id' => $operator->id, 'discounts' => $this->discounts(),
            'notes' => trim(($this->guests > 0 ? __(':n guests', ['n' => $this->guests]).'. ' : '').$this->orderNote) ?: null,
            'idempotency_key' => 'pos-'.Str::uuid()->toString(),
        ]);

        if ($order->dining_table_id !== null) {
            DiningTable::query()->whereKey($order->dining_table_id)->update(['status' => DiningTableStatus::Occupied]);
        }

        $this->resetOrder();
        $this->orderId = $order->id;
        $this->payAmount = $this->major($order->total_minor);
        Notification::make()->success()->title(__('Order #:n sent to the kitchen', ['n' => $order->daily_number]))->send();

        return $order;
    }

    /** @return list<array<string, mixed>> */
    private function lines(): array
    {
        return array_map(fn ($l) => ['menu_item_id' => $l['item'], 'variation_id' => $l['variation'], 'quantity' => $l['quantity'], 'addons' => $l['addons'], 'notes' => $l['notes'] ?: null], $this->cart);
    }

    private function resetOrder(): void
    {
        $this->waiterId = null;
        $this->pickupAt = null;
        $this->splitItems = [];
        $this->cart = [];
        $this->code = '';
        $this->manualDiscountId = null;
        $this->giftId = null;
        $this->customerId = null;
        $this->customerName = '';
        $this->tableId = null;
        $this->guests = 0;
        $this->orderNote = '';
        $this->noteLine = null;
    }

    /** Pay: sends the basket first when it has not gone to the kitchen yet, then opens the payment window. */
    public function startPayment(): void
    {
        if ($this->cart !== []) {
            $this->send();
        }

        $order = $this->order() ?? throw ValidationException::withMessages(['cart' => __('Add dishes or choose an open order first.')]);
        $this->payAmount = $this->major($this->due($order));
        $this->payMethod = 'cash';
        $this->paidReference = null;
        $this->dispatch('open-pos-modal', id: 'pay');
    }

    public function newOrder(): void
    {
        $this->resetOrder();
        $this->orderId = null;
        $this->paidReference = null;
        $this->dispatch('close-pos-modal');
    }

    /** @return array<int, string> */
    public function staffOptions(): array
    {
        return User::query()->whereIn('id', Membership::query()->where('status', 'active')->select('user_id'))->orderBy('name')->pluck('name', 'id')->all();
    }

    public function assignWaiter(): void
    {
        $order = $this->order() ?? abort(404);
        $order->forceFill(['waiter_id' => $this->waiterId])->save();
        activity('orders')->causedBy($this->operator() ?? auth()->user())->performedOn($order)->event('order.waiter')->withProperties(['waiter_id' => $this->waiterId])->log('Waiter assigned');
        Notification::make()->success()->title(__('Waiter assigned'))->send();
    }

    /** Moves an open dine-in order to another table. */
    public function moveTable(int $tableId): void
    {
        $order = $this->order() ?? abort(404);
        $table = DiningTable::query()->where('branch_id', $order->branch_id)->findOrFail($tableId);
        $old = $order->dining_table_id;
        $order->forceFill(['dining_table_id' => $table->id, 'table_name' => $table->name, 'type' => OrderType::DineIn])->save();
        $table->forceFill(['status' => DiningTableStatus::Occupied])->save();

        if ($old !== null && ! Order::query()->where('dining_table_id', $old)->whereNotIn('status', [OrderStatus::Completed, OrderStatus::Cancelled])->exists()) {
            DiningTable::query()->whereKey($old)->update(['status' => DiningTableStatus::Available]);
        }

        activity('orders')->causedBy($this->operator() ?? auth()->user())->performedOn($order)->event('order.table_moved')->withProperties(['from' => $old, 'to' => $table->id])->log('Table moved');
        Notification::make()->success()->title(__('Moved to :table', ['table' => $table->name]))->send();
    }

    /** Split by item: the amount becomes the total of the ticked items. */
    public function updatedSplitItems(): void
    {
        $order = $this->order();
        if ($order !== null && $this->splitItems !== []) {
            $this->payAmount = $this->major(min($this->due($order), app(TakePayment::class)->itemsAmount($order, $this->splitSelection($order))));
        }
    }

    /** @return array<int, int> Ticked unpaid lines with their remaining quantity. */
    private function splitSelection(Order $order): array
    {
        $paid = app(TakePayment::class)->paidItems($order);
        $chosen = [];
        foreach ($order->items->whereIn('id', array_map(intval(...), $this->splitItems)) as $item) {
            $left = $item->quantity - ($paid[$item->id] ?? 0);
            if ($left > 0) {
                $chosen[$item->id] = $left;
            }
        }

        return $chosen;
    }

    /** @return array<int, int> */
    public function paidLines(): array
    {
        $order = $this->order();

        return $order === null ? [] : app(TakePayment::class)->paidItems($order);
    }

    /** What the customer-facing screen shows, refreshed on every change. */
    public function dehydrate(): void
    {
        if ($this->registerId === null) {
            return;
        }

        $order = $this->order();
        Cache::put('pos-display.'.tenant()?->getTenantKey().'.'.$this->registerId, [
            'lines' => array_map(fn ($l) => ['name' => $l['name'], 'options' => $l['options'], 'quantity' => $l['quantity'], 'total' => $l['unit'] * $l['quantity']], $this->cart),
            'order' => $order === null ? null : ['number' => $order->daily_number, 'total' => $order->total_minor, 'due' => $this->due($order),
                'items' => $order->items->map(fn ($i) => ['name' => $i->name, 'quantity' => $i->quantity, 'total' => $i->total_minor])->all()],
            'estimate' => $this->cartTotal() - $this->preview(),
            'paid' => $this->paidReference !== null, 'change' => $this->paidChange,
            'at' => now()->toIso8601String(),
        ], now()->addHours(12));
    }

    public function order(): ?Order
    {
        return $this->orderId === null ? null : Order::query()->with(['items.addons', 'payments', 'branch'])->find($this->orderId);
    }

    public function due(Order $order): int
    {
        return max(0, $order->total_minor - app(TakePayment::class)->paid($order));
    }

    /** @return Collection<int, Order> */
    public function openOrders(): Collection
    {
        return Order::query()->where('branch_id', $this->branch()?->id)->where('status', '!=', OrderStatus::Cancelled)
            ->where('payment_status', PaymentStatus::Pending)->where('placed_at', '>=', now()->subDay())->latest('placed_at')->limit(40)->get();
    }

    public function selectOrder(int $id): void
    {
        $order = Order::query()->findOrFail($id);
        $this->cart = [];
        $this->orderId = $order->id;
        $this->payAmount = $this->major($this->due($order));
        $this->dispatch('pos-show', tab: 'order');
    }

    /** Hold: park the basket on this device and start another. */
    public function hold(): void
    {
        if ($this->cart === []) {
            return;
        }

        $held = (array) session($this->key('held'), []);
        $held[(string) Str::uuid()] = [
            'label' => $this->selectedTable()->name ?? ($this->customer()->name ?? ($this->customerName ?: __('Held order'))), 'at' => now()->format('H:i'),
            'total' => $this->cartTotal(), 'state' => ['cart' => $this->cart, 'orderType' => $this->orderType, 'tableId' => $this->tableId, 'customerId' => $this->customerId, 'customerName' => $this->customerName, 'guests' => $this->guests, 'orderNote' => $this->orderNote],
        ];
        session([$this->key('held') => $held]);
        $this->resetOrder();
        Notification::make()->success()->title(__('Order held'))->send();
    }

    /** @return array<string, array{label: string, at: string, total: int, state: array<string, mixed>}> */
    public function held(): array
    {
        return (array) session($this->key('held'), []);
    }

    public function resume(string $id): void
    {
        $held = $this->held();
        if (! isset($held[$id])) {
            return;
        }

        foreach ((array) $held[$id]['state'] as $property => $value) {
            $this->{$property} = $value;
        }
        unset($held[$id]);
        session([$this->key('held') => $held]);
        $this->orderId = null;
        $this->dispatch('pos-show', tab: 'order');
    }

    /** Cancel: an unsent basket is cleared; a sent order is cancelled with a reason. */
    public function cancelOrder(): void
    {
        $order = $this->order();

        if ($order === null) {
            $this->resetOrder();
            $this->dispatch('close-pos-modal');

            return;
        }

        abort_unless(auth()->user()?->can('orders.cancel'), 403);
        $reason = Reason::query()->where('type', ReasonType::Cancel)->find($this->cancelReason) ?? throw ValidationException::withMessages(['cancelReason' => __('Choose a reason.')]);
        app(ChangeOrderStatus::class)->handle($order, OrderStatus::Cancelled, $this->operator() ?? auth()->user(), $reason->label);
        $this->orderId = null;
        $this->cancelReason = null;
        $this->dispatch('close-pos-modal');
        Notification::make()->success()->title(__('Order cancelled'))->send();
    }

    /** @return array<int, string> */
    public function cancelReasons(): array
    {
        return OrderResource::reasons(ReasonType::Cancel);
    }

    // ---------------------------------------------------------------- payment

    public function pay(): void
    {
        $operator = $this->operator() ?? throw ValidationException::withMessages(['pin' => __('Sign in with your PIN first.')]);
        $order = $this->order() ?? throw ValidationException::withMessages(['payAmount' => __('Choose an order to pay.')]);
        $tendered = Money::toMinor($this->payAmount);

        $payment = $this->payMethod === 'gift_card'
            ? (app(GiftCards::class)->pay($this->giftCode, $order, $tendered, $operator) ?? throw ValidationException::withMessages(['payAmount' => __('Nothing is due.')]))
            : app(TakePayment::class)->pay($order, $this->payMethod, $tendered, $this->payMethod === 'cash' ? $tendered : null, by: $operator, items: $this->splitItems !== [] ? $this->splitSelection($order) : null);
        $this->splitItems = [];

        $due = $this->due($order);
        $change = $this->payMethod === 'cash' ? max(0, $tendered - $payment->amount_minor) : 0;

        if ($due <= 0) {
            $this->paidReference = $order->reference;
            $this->paidChange = $change;
            $this->payAmount = null;
        } else {
            $this->payAmount = $this->major($due);
            Notification::make()->info()->title(__('Part paid. :amount still due.', ['amount' => Money::format($due)]))->send();
        }
    }

    private function major(int $minor): string
    {
        return number_format($minor / (10 ** Money::decimals()), Money::decimals(), '.', '');
    }

    /**
     * Exact, then the next round notes above it.
     *
     * @return list<int>
     */
    public function quickAmounts(int $due): array
    {
        $step = 10 ** Money::decimals();
        $amounts = [$due];
        foreach ([5, 10, 20, 50, 100] as $note) {
            $round = (int) (ceil($due / ($note * $step)) * $note * $step);
            if ($round > $due && ! in_array($round, $amounts, true)) {
                $amounts[] = $round;
            }
        }

        return array_slice($amounts, 0, 5);
    }

    // ---------------------------------------------------------------- cash movements

    /** @return array<int, string> */
    public function cashReasons(): array
    {
        return OrderResource::reasons(ReasonType::CashMovement);
    }

    public function moveCash(): void
    {
        abort_unless(auth()->user()?->can('cash.move'), 403);
        $session = $this->posSession() ?? throw ValidationException::withMessages(['cashAmount' => __('Open the register first.')]);
        app(RegisterSessions::class)->move($session, $this->cashType, Money::toMinor($this->cashAmount), $this->cashReason, $this->cashNote ?: null, $this->operator() ?? auth()->user());
        $this->cashAmount = null;
        $this->cashNote = '';
        Notification::make()->success()->title(__('Cash recorded'))->send();
    }

    public function unreadNotifications(): int
    {
        return auth()->user()?->unreadNotifications()->count() ?? 0;
    }
}
