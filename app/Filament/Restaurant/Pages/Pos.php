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
use App\Events\Orders\KitchenItemChanged;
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
use App\Models\OrderItem;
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

    /** Filters the Orders tab (daily number, reference, customer or table). */
    public string $orderSearch = '';

    public string $newPhone = '';

    public ?int $manualDiscountId = null;

    public ?int $giftId = null;

    public ?int $redeemReward = null;

    public string $giftCode = '';

    public ?int $editingItem = null;

    public ?int $editingVariation = null;

    /** @var array<int, bool|int|string> */
    public array $editingAddons = [];

    public int $editingQuantity = 1;

    public string $editingNote = '';

    public ?int $noteLine = null;

    public ?int $orderId = null;

    public string $payMethod = 'cash';

    public ?string $payAmount = null;

    public ?string $paidReference = null;

    public int $paidChange = 0;

    /** Client-generated UUID so a double tap / retry of the same payment never charges twice. */
    public ?string $payKey = null;

    public string $rightTab = 'tables';

    public ?int $zoneId = null;

    public string $tableView = 'grid';

    public ?string $float = '200';

    public string $cashType = 'in';

    public ?string $cashAmount = null;

    public ?int $cashReason = null;

    public string $cashNote = '';

    /** Optional card terminal reference / last 4 digits, kept with the card payment for the records. */
    public string $cardReference = '';

    public ?int $cancelReason = null;

    public ?int $waiterId = null;

    public ?string $pickupAt = null;

    // Delivery: a chosen zone sets the fee; no zone = the address is outside all zones, so the order is blocked.
    public ?int $deliveryZoneId = null;

    public string $deliveryAddress = '';

    /** @var list<int> Tables chosen to merge together */
    public array $mergePick = [];

    public string $holdLabel = '';

    public ?string $refundAmount = null;

    public string $refundReason = '';

    public bool $refundRestock = false;

    /** Which recorded payment (method) to refund against; defaults to the original. */
    public ?int $refundPaymentId = null;

    /** @var list<int> Incoming online/QR order ids already seen, so only truly-new ones chime. */
    public array $seenIncoming = [];

    /** @var list<int> Items chosen for "split by item" */
    public array $splitItems = [];

    // New POS: inline register create, session close counting, and the draft that survives a refresh.
    public string $registerName = '';

    public ?string $closeCount = null;

    public string $closeNotes = '';

    /** Denomination tally counted into the drawer at close: minor value => count. */
    public array $closeDenominations = [];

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
        $this->restoreDraft();
        $this->seenIncoming = $this->incomingOrders()->pluck('id')->all();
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

    /**
     * Feature flag: the rebuilt 3-panel POS is opt-in per tenant (setting "pos.new_ui").
     * Until all phases ship and the owner switches it on, the current POS keeps serving — so a
     * live restaurant never breaks mid-rebuild.
     */
    public function newUi(): bool
    {
        return (bool) app(TenantSettings::class)->get('pos.new_ui', $this->branch());
    }

    /**
     * Pick the view in the page class, not inside a single Blade `@if`. A top-level
     * `@if` makes the component's root a Livewire conditional block, so `wire:id` never
     * lands on the real root and every `wire:*` inside the POS stops firing.
     */
    public function getView(): string
    {
        return $this->newUi() ? 'filament.restaurant.pos-new' : 'filament.restaurant.pos';
    }

    public function posSession(): ?PosSession
    {
        return $this->register()?->openSession();
    }

    /** The person working the till: their PIN sign-in, or the signed-in user when PINs are off. */
    public function operator(): ?User
    {
        // An explicit "Switch staff" sends everyone back to "Who is serving?", even when PINs
        // are off and operator() would otherwise fall straight back to the signed-in user.
        if (session($this->key('signed_out'))) {
            return null;
        }

        $id = session($this->key('operator'));
        if ($id !== null) {
            return User::query()->whereIn('id', Membership::query()->where('status', 'active')->select('user_id'))->find($id);
        }

        // With PINs off and nobody picked yet, the signed-in user serves by default.
        return $this->requiresPin() ? null : auth()->user();
    }

    /** Whether this branch makes staff enter a PIN to serve. */
    public function requiresPin(): bool
    {
        $branch = $this->branch();

        return $branch === null || (bool) app(TenantSettings::class)->get('pos.require_pin', $branch);
    }

    /**
     * Everyone who can be serving. Staff without a POS PIN are shown too, so the screen can
     * point the owner at where to set one, instead of the person silently not appearing.
     *
     * @return Collection<int, User>
     */
    public function staff(): Collection
    {
        return User::query()->whereIn('id', Membership::query()->where('status', 'active')->select('user_id'))->orderBy('name')->get();
    }

    /** The active membership for the staff member currently entering a PIN, if any. */
    public function pinMembership(): ?Membership
    {
        return $this->pinUserId === null
            ? null
            : Membership::query()->where('user_id', $this->pinUserId)->where('status', 'active')->first();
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

    /** The HR employee linked to the picked staff member, when the HR add-on is on. */
    private function clockEmployee(): ?\App\Models\Hr\Employee
    {
        if (! RestaurantResource::moduleOn('hr') || $this->pinUserId === null) {
            return null;
        }
        $user = User::query()->find($this->pinUserId);

        return $user === null ? null : app(\App\Support\Hr\ClockService::class)->employeeFor($user);
    }

    public function canClock(): bool
    {
        return $this->clockEmployee() !== null;
    }

    public function clockedIn(): bool
    {
        $employee = $this->clockEmployee();

        return $employee !== null && app(\App\Support\Hr\ClockService::class)->isClockedIn($employee);
    }

    /** User ids of staff currently clocked in, for the status badges on the "Who is serving?" tiles. */
    public function clockedInUserIds(): array
    {
        if (! RestaurantResource::moduleOn('hr')) {
            return [];
        }
        $service = app(\App\Support\Hr\ClockService::class);

        return \App\Models\Hr\Employee::query()->whereNotNull('user_id')->get(['id', 'user_id'])
            ->filter(fn ($e) => $service->isClockedIn($e))->pluck('user_id')->all();
    }

    /** Clock the picked staff member in or out from the POS PIN screen (toggles their current state). */
    public function clock(): void
    {
        $employee = $this->clockEmployee();
        if ($employee === null) {
            return;
        }
        // PIN-confirm when the branch requires one, reusing the PIN already entered on this screen.
        if ($this->requiresPin()) {
            $membership = $this->pinMembership();
            if ($membership === null || ! app(PosPin::class)->check($membership, $this->pin)) {
                $this->pin = '';
                throw ValidationException::withMessages(['pin' => __('Enter your PIN to clock in or out.')]);
            }
        }
        $type = app(\App\Support\Hr\ClockService::class)->toggle($employee, 'pos_pin');
        $this->pin = '';
        Notification::make()->success()->title($type === 'in' ? __('Clocked in') : __('Clocked out'))->send();
    }

    public function signIn(): void
    {
        $membership = Membership::query()->where('user_id', $this->pinUserId)->where('status', 'active')->firstOrFail();

        if (! app(PosPin::class)->check($membership, $this->pin)) {
            $this->pin = '';
            throw ValidationException::withMessages(['pin' => __('That PIN is not right.')]);
        }

        session([$this->key('operator') => $membership->user_id]);
        session()->forget($this->key('signed_out'));
        $this->pinUserId = null;
        $this->pin = '';
    }

    /** Take over the till without a PIN (only when this branch doesn't require one). */
    public function takeOver(): void
    {
        abort_if($this->requiresPin(), 403);
        $membership = Membership::query()->where('user_id', $this->pinUserId)->where('status', 'active')->firstOrFail();
        session([$this->key('operator') => $membership->user_id]);
        session()->forget($this->key('signed_out'));
        $this->pinUserId = null;
    }

    public function signOut(): void
    {
        session()->forget($this->key('operator'));
        session([$this->key('signed_out') => true]);
        $this->pinUserId = null;
    }

    public function openRegister(): void
    {
        $register = $this->register() ?? abort(404);
        abort_unless(auth()->user()?->can('register.open'), 403);
        app(RegisterSessions::class)->open($register, Money::toMinor($this->float), $this->operator() ?? auth()->user());
    }

    /** Owners/managers can add the first register without leaving the POS. */
    public function createRegister(): void
    {
        abort_unless(auth()->user()?->can('register.open'), 403);
        $name = trim($this->registerName);
        $branchId = $this->branch()?->id ?? Branch::query()->where('is_default', true)->value('id') ?? Branch::query()->value('id');
        if ($name === '' || $branchId === null) {
            throw ValidationException::withMessages(['registerName' => __('Name the register.')]);
        }
        $register = Register::query()->create(['branch_id' => $branchId, 'name' => mb_substr($name, 0, 60)]);
        $this->registerId = $register->id;
        $this->registerName = '';
    }

    /** The X/Z figures for the open session (reused from the one RegisterSessions report). */
    public function sessionReport(): array
    {
        $session = $this->posSession();

        return $session === null ? [] : app(RegisterSessions::class)->report($session);
    }

    /**
     * Cash denominations for the drawer count, largest first, in the restaurant's currency minor units.
     * A denomination tally at close is optional; when used it is the source of truth for the counted total.
     *
     * @return list<int>
     */
    public function denominations(): array
    {
        $unit = 10 ** Money::decimals();

        return [100 * $unit, 50 * $unit, 20 * $unit, 10 * $unit, 5 * $unit, 2 * $unit, $unit, (int) ($unit / 2), (int) ($unit / 5), (int) ($unit / 10)];
    }

    /** Close the till with a counted-cash total (or a denomination tally); the service computes variance. */
    public function closeRegister(): void
    {
        abort_unless(auth()->user()?->can('register.close'), 403);
        $session = $this->posSession() ?? throw ValidationException::withMessages(['closeCount' => __('No open register.')]);
        $tally = array_filter(array_map(intval(...), $this->closeDenominations), fn ($n) => $n > 0);
        app(RegisterSessions::class)->close($session, Money::toMinor($this->closeCount), $this->operator() ?? auth()->user(), $this->closeNotes ?: null, $tally ?: null);
        $this->closeCount = null;
        $this->closeNotes = '';
        $this->closeDenominations = [];
        $this->forgetDraft();
        Notification::make()->success()->title(__('Register closed'))->send();
    }

    /** Where the unsent basket is parked so it survives a page refresh, tied to this register session. */
    private function draftKey(): ?string
    {
        return $this->registerId === null ? null : 'pos-draft.'.tenant()?->getTenantKey().'.'.$this->registerId;
    }

    private function saveDraft(): void
    {
        if (($key = $this->draftKey()) === null) {
            return;
        }
        if ($this->cart === [] && $this->orderId === null) {
            Cache::forget($key);

            return;
        }
        Cache::put($key, ['cart' => $this->cart, 'orderType' => $this->orderType, 'tableId' => $this->tableId,
            'customerId' => $this->customerId, 'customerName' => $this->customerName, 'guests' => $this->guests,
            'orderNote' => $this->orderNote, 'orderId' => $this->orderId], now()->addHours(12));
    }

    private function restoreDraft(): void
    {
        if ($this->cart !== [] || $this->orderId !== null || ($key = $this->draftKey()) === null) {
            return;
        }
        foreach ((array) Cache::get($key, []) as $property => $value) {
            $this->{$property} = $value;
        }
    }

    private function forgetDraft(): void
    {
        if (($key = $this->draftKey()) !== null) {
            Cache::forget($key);
        }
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
            $this->editingQuantity = 1;
            $this->editingNote = '';
            $this->resetValidation('editingAddons');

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
                throw ValidationException::withMessages(['editingAddons' => $this->chooseMessage($group)]);
            }

            foreach ($chosen as $id) {
                $addons[(int) $id] = 1;
            }
        }

        $this->push($item, $this->editingVariation, $addons, max(1, $this->editingQuantity), trim($this->editingNote));
        $this->editingItem = null;
    }

    /** Friendly "choose…" copy for an option group, instead of "Choose 1 to 1 for Spice level.". */
    private function chooseMessage(\App\Models\AddonGroup $group): string
    {
        $name = mb_strtolower((string) $group->name);

        return match (true) {
            $group->min_select === 1 && $group->max_select === 1 => __('Choose a :group.', ['group' => $name]),
            $group->min_select > 0 => __('Choose at least :min for :group.', ['min' => $group->min_select, 'group' => $name]),
            default => __('Choose up to :max for :group.', ['max' => $group->max_select, 'group' => $name]),
        };
    }

    /** Live unit × quantity price for the options modal's add button. */
    public function editingPrice(): int
    {
        $item = $this->editing();
        if ($item === null) {
            return 0;
        }

        $size = $this->editingVariation ? $item->variations->firstWhere('id', $this->editingVariation) : null;
        $addonsMinor = 0;
        foreach ($item->addonGroups as $group) {
            $chosen = $group->max_select === 1
                ? array_filter([(int) ($this->editingAddons['g'.$group->id] ?? 0)])
                : array_keys(array_filter(array_intersect_key($this->editingAddons, array_flip($group->addons->modelKeys()))));
            $addonsMinor += (int) $group->addons->whereIn('id', $chosen)->sum('price_minor');
        }

        return (($size->price_minor ?? $item->price_minor) + $addonsMinor) * max(1, $this->editingQuantity);
    }

    /** @param array<int, int> $addons */
    private function push(MenuItem $item, ?int $variation, array $addons, int $quantity = 1, string $notes = ''): void
    {
        $chosen = $item->addonGroups->flatMap->addons->whereIn('id', array_keys($addons));
        $size = $variation ? $item->variations->firstWhere('id', $variation) : null;
        $unit = ($size->price_minor ?? $item->price_minor) + (int) $chosen->sum('price_minor');
        $options = array_values(array_filter([$size?->name, ...$chosen->pluck('name')->all()]));

        // Same dish with the same choices and no note: add to the existing line.
        if ($notes === '') {
            foreach ($this->cart as $i => $line) {
                if ($line['item'] === $item->id && $line['variation'] === $variation && $line['addons'] === $addons && $line['notes'] === '') {
                    $this->cart[$i]['quantity'] += $quantity;

                    return;
                }
            }
        }

        $this->cart[] = ['item' => $item->id, 'name' => $item->name, 'variation' => $variation, 'addons' => $addons, 'options' => $options, 'quantity' => $quantity, 'unit' => $unit, 'notes' => $notes];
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

    /**
     * Why the entered code/discount cannot apply (null when it applies, or nothing is entered). Never
     * throws — this is what tells the cashier a code is invalid, online-only or first-order-only, instead
     * of the field silently doing nothing. Website coupons are valid at the POS unless their own rules
     * (order_types, weekdays, customer caps) exclude this order.
     */
    public function codeError(): ?string
    {
        if ($this->code === '' && $this->manualDiscountId === null && $this->giftId === null) {
            return null;
        }
        try {
            $this->discounts();

            return null;
        } catch (ValidationException $e) {
            return collect($e->errors())->flatten()->first();
        }
    }

    /** True when the entered code actually took money off this order. */
    public function codeApplied(): bool
    {
        return ($this->code !== '' || $this->manualDiscountId !== null || $this->giftId !== null) && $this->preview() > 0;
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

    /** @return array<int, string> Delivery zones for this branch (id => "name · fee"). */
    public function deliveryZoneOptions(): array
    {
        $branchId = $this->branch()?->id;

        return $branchId === null ? [] : \App\Models\DeliveryZone::query()->where('branch_id', $branchId)->where('is_active', true)
            ->orderBy('priority')->orderBy('name')->get()
            ->mapWithKeys(fn ($z) => [$z->id => $z->name.' · '.Money::format((int) $z->fee_minor)])->all();
    }

    /** The delivery fee from the chosen zone (0 for other order types or when no zone is picked). */
    public function deliveryFee(): int
    {
        if ($this->orderType !== 'delivery' || $this->deliveryZoneId === null) {
            return 0;
        }

        return (int) (\App\Models\DeliveryZone::query()->where('branch_id', $this->branch()?->id)->whereKey($this->deliveryZoneId)->value('fee_minor') ?? 0);
    }

    /** Merge two or more tables into one bill (reuses the existing TableMerge). */
    public function mergeTables(): void
    {
        abort_unless(auth()->user()?->can('pos.use'), 403);
        $ids = array_values(array_unique(array_filter(array_map('intval', $this->mergePick))));
        if (count($ids) < 2) {
            throw ValidationException::withMessages(['mergePick' => __('Pick at least two tables to merge.')]);
        }
        \App\Models\TableMerge::query()->create([
            'branch_id' => $this->branch()?->id, 'primary_table_id' => $ids[0], 'table_ids' => $ids,
            'merged_by_id' => ($this->operator() ?? auth()->user())?->id, 'merged_at' => now(),
        ]);
        $this->mergePick = [];
        Notification::make()->success()->title(__('Tables merged'))->send();
    }

    /** Undo a merge: end the active TableMerge whose primary is this table. */
    public function unmergeTables(int $primaryId): void
    {
        abort_unless(auth()->user()?->can('pos.use'), 403);
        \App\Models\TableMerge::query()->where('branch_id', $this->branch()?->id)->whereNull('ended_at')
            ->where('primary_table_id', $primaryId)->update(['ended_at' => now()]);
    }

    /** Accept an incoming online/QR order with a prep time. */
    public function acceptOrder(int $id, ?int $prepMinutes = null): void
    {
        abort_unless(auth()->user()?->can('orders.status'), 403);
        $order = Order::query()->where('branch_id', $this->branch()?->id)->findOrFail($id);
        $accepted = app(ChangeOrderStatus::class)->handle($order, OrderStatus::Accepted, $this->operator() ?? auth()->user());
        if ($prepMinutes) {
            $accepted->forceFill(['estimated_ready_at' => now()->addMinutes($prepMinutes)])->save();
        }
        Notification::make()->success()->title(__('Order #:n accepted', ['n' => $accepted->daily_number]))->send();
    }

    /**
     * Close out a settled order from the POS: walk it to Completed so it leaves the live board and its
     * table is freed (ChangeOrderStatus frees the table on a final status). Payment alone never completes
     * an order — the kitchen flow does — so this gives the counter an explicit "we're done here" action.
     */
    public function completeOrder(): void
    {
        abort_unless(auth()->user()?->can('orders.status'), 403);
        $order = $this->order() ?? throw ValidationException::withMessages(['status' => __('Choose an order to complete.')]);

        if (in_array($order->status, [OrderStatus::Completed, OrderStatus::Cancelled], true)) {
            return;
        }
        if ($order->balanceDue() > 0) {
            throw ValidationException::withMessages(['status' => __('Take the payment before closing the order.')]);
        }

        $by = $this->operator() ?? auth()->user();

        // Step through the allowed transitions to Completed (dine-in/pickup: … → Ready → Completed;
        // delivery: … → Ready → Out for delivery → Completed). Each step is guarded by ChangeOrderStatus.
        $guard = 0;
        while (! in_array($order->status, [OrderStatus::Completed, OrderStatus::Cancelled], true) && $guard++ < 8) {
            $next = collect($order->status->nextStatuses($order->type))->first(fn (OrderStatus $s): bool => $s !== OrderStatus::Cancelled);
            if ($next === null) {
                break;
            }
            app(ChangeOrderStatus::class)->handle($order, $next, $by);
            $order = $order->refresh();
        }

        Notification::make()->success()->title(__('Order #:n completed', ['n' => $order->daily_number]))->send();
    }

    /** Reject an incoming order with a reason (cancels it). */
    public function rejectOrder(int $id, string $reason): void
    {
        abort_unless(auth()->user()?->can('orders.cancel'), 403);
        $order = Order::query()->where('branch_id', $this->branch()?->id)->findOrFail($id);
        app(ChangeOrderStatus::class)->handle($order, OrderStatus::Cancelled, $this->operator() ?? auth()->user(), mb_substr($reason, 0, 255));
    }

    /** Void one already-sent line. Sent items are locked, so only a manager can void, and a reason is logged. */
    public function voidItem(int $itemId, string $reason): void
    {
        abort_unless(auth()->user()?->can('orders.manage'), 403);
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['void' => __('Give a reason to void the item.')]);
        }

        // An order must never be left with nothing on it: void the last live item and it becomes a
        // zombie (totals of 0, no kitchen ticket). Cancel the whole order instead.
        $order = Order::query()->findOrFail($this->orderId);
        $item = OrderItem::query()->where('order_id', $order->id)->findOrFail($itemId);
        if ($item->kitchen_status !== 'void'
            && ! OrderItem::query()->where('order_id', $order->id)->where('id', '!=', $item->id)->where('kitchen_status', '!=', 'void')->exists()) {
            Notification::make()->danger()->title(__('This is the only item left. Cancel the whole order instead.'))->send();

            return;
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($itemId, $reason): void {
            $order = Order::query()->lockForUpdate()->findOrFail($this->orderId);
            $item = OrderItem::query()->where('order_id', $order->id)->findOrFail($itemId);
            if ($item->kitchen_status === 'void') {
                return;
            }
            $item->forceFill(['kitchen_status' => 'void'])->save();
            $this->recomputeOrderTotals($order);
            activity('orders')->causedBy($this->operator() ?? auth()->user())->performedOn($order)
                ->event('order.item_voided')->withProperties(['item' => $item->name, 'amount' => $item->total_minor, 'reason' => $reason])->log('Item voided');
            KitchenItemChanged::dispatch($order);
        });
        Notification::make()->success()->title(__('Item voided'))->send();
    }

    /**
     * Rebuild an order's money fields from the lines that are still live, keeping the orders_total check
     * ({@see 2026_11_25_000090_create_order_tables}) satisfied for inclusive and exclusive tax alike. We
     * recompute rather than subtract one line's amounts, because that mishandled tax-inclusive prices
     * (where the tax sits inside the subtotal) and could leave total + discount ≠ subtotal + tax + fees.
     */
    private function recomputeOrderTotals(Order $order): void
    {
        // The order keeps tax inside the price (inclusive) when it carries tax_included_minor; otherwise
        // tax is added on top (exclusive). A tax-free order lands either way — the formulas coincide.
        $inclusive = (int) $order->tax_included_minor > 0;

        $subtotal = 0;
        $tax = 0;
        $discount = 0;

        foreach (OrderItem::query()->where('order_id', $order->id)->where('kitchen_status', '!=', 'void')->get() as $line) {
            $gross = (int) $line->total_minor;
            $lineTax = (int) $line->tax_minor;
            $lineDiscount = (int) $line->discount_minor;

            // subtotal_minor is the pre-discount gross, with tax excluded only when tax is added on top.
            $subtotal += $inclusive ? ($gross + $lineDiscount) : ($gross - $lineTax + $lineDiscount);
            $tax += $lineTax;
            $discount += $lineDiscount;
        }

        $fees = (int) $order->delivery_fee_minor + (int) $order->service_fee_minor + (int) $order->tip_minor;

        $order->forceFill([
            'subtotal_minor' => $subtotal,
            'discount_minor' => $discount,
            'tax_minor' => $inclusive ? 0 : $tax,
            'tax_included_minor' => $inclusive ? $tax : 0,
            'total_minor' => ($subtotal - $discount) + ($inclusive ? 0 : $tax) + $fees,
        ])->save();
    }

    /** @return list<array{at: string, label: string, note: ?string}> The order's event timeline for the details modal. */
    public function timeline(): array
    {
        $order = $this->order();

        return $order === null ? [] : \App\Models\OrderStatusHistory::query()->where('order_id', $order->id)->orderBy('id')
            ->get()->map(fn ($h) => [
                'at' => \App\Support\Branches\LocalTime::of($h->created_at)?->format('H:i') ?? '',
                'label' => __(ucfirst(str_replace('_', ' ', (string) $h->to_status?->value))),
                'note' => $h->note,
            ])->all();
    }

    /** Service charge (dine-in only) from the branch setting, on the discounted subtotal. */
    public function serviceChargeMinor(): int
    {
        if ($this->orderType !== 'dine_in') {
            return 0;
        }
        $pct = (int) app(TenantSettings::class)->get('pos.service_charge_pct', $this->branch());

        return $pct > 0 ? (int) round(max(0, $this->cartTotal() - $this->preview()) * $pct / 100) : 0;
    }

    /** Add (or change) a tip on the open order; it increases the amount due. Tip = total and tip both rise. */
    public function addTip(int $minor): void
    {
        $order = $this->order();
        if ($order === null) {
            return;
        }
        $minor = max(0, $minor);
        $delta = $minor - (int) $order->tip_minor;
        $order->forceFill(['tip_minor' => $minor, 'total_minor' => max(0, $order->total_minor + $delta)])->save();
        $this->payAmount = $this->major($this->due($order->refresh()));
    }

    /** When the balance hits 0: complete the order (fires loyalty + inventory via OrderCompleted) and free the table. */
    /** Refund (part or all) of a completed order back to the original method; optionally restock. */
    public function refundOrder(): void
    {
        abort_unless(auth()->user()?->can('orders.refund'), 403);
        $order = $this->order() ?? throw ValidationException::withMessages(['refundAmount' => __('Choose an order.')]);
        $reason = trim($this->refundReason);
        if ($reason === '') {
            throw ValidationException::withMessages(['refundReason' => __('Give a reason for the refund.')]);
        }
        $amount = Money::toMinor($this->refundAmount);

        $refundable = $this->refundablePayments($order);
        $payment = ($this->refundPaymentId !== null ? $refundable->firstWhere('id', $this->refundPaymentId) : null)
            ?? $refundable->first()
            ?? throw ValidationException::withMessages(['refundAmount' => __('There is no payment to refund.')]);

        // Loyalty points are reversed automatically by ReverseLoyaltyOnRefund (OrderRefunded).
        app(TakePayment::class)->refund($payment, $amount, $reason, by: $this->operator() ?? auth()->user());
        if ($this->refundRestock) {
            app(\App\Support\Inventory\Stock::class)->reverseOrder($order->refresh());
        }
        $this->refundAmount = null;
        $this->refundReason = '';
        $this->refundRestock = false;
        $this->refundPaymentId = null;
        $this->dispatch('close-pos-modal');
        Notification::make()->success()->title(__('Refund recorded'))->send();
    }

    /**
     * Payments on the order that still have money left to refund (method => remaining), newest first.
     *
     * @return \Illuminate\Support\Collection<int, \App\Models\OrderPayment>
     */
    public function refundablePayments(?Order $order = null): \Illuminate\Support\Collection
    {
        $order ??= $this->order();
        if ($order === null) {
            return collect();
        }

        return $order->payments()->where('status', PaymentStatus::Paid)->orderByDesc('id')->get()
            ->filter(fn ($p): bool => $p->amount_minor - (int) \App\Models\OrderRefund::query()->where('order_payment_id', $p->id)->sum('amount_minor') > 0)
            ->values();
    }

    /** Pay-in / pay-out history for the open session, newest first. */
    public function cashMovements(): Collection
    {
        $session = $this->posSession();

        return $session === null ? collect() : \App\Models\CashMovement::query()->where('pos_session_id', $session->id)
            ->with('reason')->latest('id')->limit(30)->get();
    }

    /** New online/QR orders waiting at this branch (for the bell badge and the chime). */
    public function incomingOrders(): Collection
    {
        $branchId = $this->branch()?->id;

        return $branchId === null ? collect() : Order::query()->where('branch_id', $branchId)->where('status', OrderStatus::New)
            ->whereIn('channel', [OrderChannel::Website, OrderChannel::TableQr, OrderChannel::Api])
            ->where('placed_at', '>=', now()->subDay())->get();
    }

    public function incomingCount(): int
    {
        return $this->incomingOrders()->count();
    }

    /** Polled by the new POS: a ticket that was not there before rings the new-order chime. */
    public function pollIncoming(): void
    {
        $ids = $this->incomingOrders()->pluck('id')->all();
        if (array_diff($ids, $this->seenIncoming) !== []) {
            $this->dispatch('pos-new-order');
        }
        $this->seenIncoming = $ids;
    }

    public function send(bool $notify = true): ?Order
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
            if ($notify) {
                Notification::make()->success()->title(__('New items for #:n sent to the kitchen', ['n' => $order->daily_number]))->send();
            }

            return $order;
        }

        if ($type === OrderType::DineIn && $this->tableId === null) {
            $this->dispatch('pos-show', tab: 'tables');
            throw ValidationException::withMessages(['tableId' => __('Choose a table.')]);
        }

        // Delivery needs a zone; no zone means the address is outside every zone, so we block it.
        if ($type === OrderType::Delivery && $this->deliveryZoneId === null) {
            throw ValidationException::withMessages(['deliveryZoneId' => __('This address is outside your delivery zones.')]);
        }

        $order = app(PlaceOrder::class)->handle($this->branch() ?? abort(404), $type, OrderChannel::Pos, $this->lines(), [
            'waiter_id' => $this->waiterId, 'scheduled_for' => $type === OrderType::Collection && $this->pickupAt ? CarbonImmutable::parse($this->pickupAt, tenant()->timezone ?? 'UTC')->utc() : null,
            'table_id' => $type === OrderType::DineIn ? $this->tableId : null, 'customer_name' => $this->customerName ?: $this->customer()?->name, 'customer_id' => $this->customerId,
            'delivery_fee_minor' => $this->deliveryFee(), 'delivery_address' => $type === OrderType::Delivery ? ($this->deliveryAddress ?: null) : null,
            'service_fee_minor' => $this->serviceChargeMinor(),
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
        if ($notify) {
            Notification::make()->success()->title(__('Order #:n sent to the kitchen', ['n' => $order->daily_number]))->send();
        }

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
        $this->deliveryZoneId = null;
        $this->deliveryAddress = '';
    }

    /**
     * Pay & Fire: fires the basket to the kitchen (if it has not gone yet) and opens the payment window in
     * one step. The "sent to the kitchen" toast is suppressed here — the pay window is the feedback, and it
     * would otherwise read as if the order were done while payment is still open.
     */
    public function startPayment(): void
    {
        if ($this->cart !== []) {
            $this->send(notify: false);
        }

        $order = $this->order() ?? throw ValidationException::withMessages(['cart' => __('Add dishes or choose an open order first.')]);
        if ($order->balanceDue() <= 0) {
            Notification::make()->info()->title(__('This order is already paid.'))->send();

            return;
        }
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
        // A fresh order starts clean: no stale validation, no left-over search or category filter.
        $this->resetValidation();
        $this->search = '';
        $this->categoryId = null;
        $this->dispatch('close-pos-modal');
    }

    /** Picking a table clears the "Choose a table." error straight away. */
    public function updatedTableId(): void
    {
        if ($this->tableId !== null) {
            $this->resetValidation('tableId');
        }
    }

    /** Changing option choices clears the stale "Choose … for …" error for the options modal. */
    public function updatedEditingAddons(): void
    {
        $this->resetValidation('editingAddons');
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

        $this->saveDraft();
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
        return $order->balanceDue(); // single source of truth (Order model)
    }

    /** @return Collection<int, Order> */
    /**
     * The Orders tab's working set for this branch: every live order (dine-in, pickup, delivery and
     * incoming online, whatever its payment state) plus the orders completed today, newest first.
     * Zombie orders with no live item are left out, and a search term narrows the list.
     */
    public function openOrders(): Collection
    {
        $branch = $this->branch();
        $dayStart = $branch !== null ? \App\Support\Branches\BusinessDay::of($branch)->utc() : now()->startOfDay();
        $term = trim($this->orderSearch);

        return Order::query()->where('branch_id', $branch?->id)
            ->with('payments') // payment badges read captured payments; eager-load to avoid N+1
            ->whereHas('items', fn ($q) => $q->where('kitchen_status', '!=', 'void'))
            ->where(fn ($q) => $q
                ->whereNotIn('status', [OrderStatus::Completed, OrderStatus::Cancelled])
                ->orWhere(fn ($c) => $c->where('status', OrderStatus::Completed)->where('completed_at', '>=', $dayStart)))
            ->where('placed_at', '>=', now()->subDay())
            ->when($term !== '', fn ($q) => $q->where(fn ($s) => $s
                ->where('daily_number', (int) ltrim($term, '#0') ?: -1)
                ->orWhere('reference', 'like', "%{$term}%")
                ->orWhere('customer_name', 'like', "%{$term}%")
                ->orWhere('table_name', 'like', "%{$term}%")))
            ->latest('placed_at')->limit(40)->get();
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
            'label' => trim($this->holdLabel) ?: ($this->selectedTable()?->name ?? ($this->customer()?->name ?? ($this->customerName ?: __('Held order')))), 'at' => \App\Support\Branches\LocalTime::now()->format('H:i'),
            'total' => $this->cartTotal(), 'state' => ['cart' => $this->cart, 'orderType' => $this->orderType, 'tableId' => $this->tableId, 'customerId' => $this->customerId, 'customerName' => $this->customerName, 'guests' => $this->guests, 'orderNote' => $this->orderNote],
        ];
        session([$this->key('held') => $held]);
        $this->holdLabel = '';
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

        // Anything already sent to the kitchen can only be cancelled by a manager; cancelling voids its KDS tickets.
        $sent = OrderItem::query()->where('order_id', $order->id)->exists();
        abort_unless(auth()->user()?->can($sent ? 'orders.manage' : 'orders.cancel'), 403);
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
            : app(TakePayment::class)->pay($order, $this->payMethod, $tendered, $this->payMethod === 'cash' ? $tendered : null, by: $operator, items: $this->splitItems !== [] ? $this->splitSelection($order) : null, idempotencyKey: $this->payKey);

        // Keep the typed card/terminal reference with the payment (meta, not gateway_reference, which
        // is deduped for idempotency — two cards ending 1234 must still each take payment).
        if ($this->payMethod === 'card' && trim($this->cardReference) !== '') {
            $payment->forceFill(['meta' => array_merge((array) $payment->meta, ['reference' => trim($this->cardReference)])])->save();
        }
        $this->cardReference = '';
        $this->splitItems = [];
        // Fresh key for any next payment; a double-fire of THIS submit already deduped on the old key
        // inside TakePayment (row lock + idempotency key), so a second $85 can never be recorded.
        $this->payKey = (string) \Illuminate\Support\Str::uuid();

        // Recompute the balance from a fresh read: $order was loaded (with its payments) before this
        // payment was inserted, so its loaded relation is stale. Reloading avoids falsely taking the
        // "part paid" branch (which left the modal open on a fully-paid order).
        $order->load('payments');
        $change = $this->payMethod === 'cash' ? max(0, $tendered - $payment->amount_minor) : 0;

        if ($order->balanceDue() <= 0) {
            // Settled. Close the modal and confirm with a toast; the order panel then shows "Paid in full".
            // Payment never advances the kitchen/fulfilment status: the ticket stays on the KDS until the
            // kitchen bumps it, and the order completes (and frees the table) through ChangeOrderStatus.
            $this->paidReference = $order->reference;
            $this->paidChange = $change;
            $this->payAmount = null;
            $this->payKey = null;
            $this->dispatch('close-pos-modal');
            Notification::make()->success()
                ->title($change > 0
                    ? __('Paid :amount · change :change', ['amount' => Money::format($payment->amount_minor), 'change' => Money::format($change)])
                    : __('Paid :amount', ['amount' => Money::format($payment->amount_minor)]))
                ->send();
        } else {
            $this->payAmount = $this->major($order->balanceDue());
            Notification::make()->info()->title(__('Part paid. :amount still due.', ['amount' => Money::format($order->balanceDue())]))->send();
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
        // Clear the whole form so the next movement starts fresh (the reason stuck before).
        $this->cashAmount = null;
        $this->cashNote = '';
        $this->cashReason = null;
        Notification::make()->success()->title(__('Cash recorded'))->send();
    }

    public function unreadNotifications(): int
    {
        return auth()->user()?->unreadNotifications()->count() ?? 0;
    }
}
