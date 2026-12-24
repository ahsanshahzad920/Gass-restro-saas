<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Pages;

use App\Actions\Orders\ChangeOrderStatus;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentStatus;
use App\Events\Orders\KitchenItemChanged;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\Branch;
use App\Models\Order;
use App\Models\OrderItem;
use App\Support\Settings\TenantSettings;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Kitchen screen. Orders from the POS, table QR codes and delivery apps appear here as ticket cards.
 * Items move new → preparing → ready; when every item is ready the order is ready. It polls every
 * 5 seconds, so it works without a socket server. Live timers tick client-side (Alpine), not from polls.
 */
class Kds extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'lucide-chef-hat';

    protected static string|UnitEnum|null $navigationGroup = 'Today';

    protected static ?int $navigationSort = 40;

    protected static ?string $slug = 'kds';

    protected string $view = 'filament.restaurant.kds';

    /** Full-screen, like the POS: the shared chrome-free panel layout (no sidebar, no topbar). */
    protected static string $layout = 'filament-panels::components.layout.base';

    protected Width|string|null $maxContentWidth = Width::Full;

    #[Url]
    public ?int $branch = null;

    #[Url]
    public ?string $station = null;

    #[Url]
    public string $tab = 'active';

    #[Url]
    public string $search = '';

    /** all|dine_in|pickup|delivery|qr|online */
    #[Url]
    public string $type = 'all';

    /** priority|oldest|newest */
    #[Url]
    public string $sort = 'priority';

    /** Late-after threshold in minutes; null = fall back to the tenant setting (or 15). */
    #[Url]
    public ?int $late = null;

    public bool $showStale = false;

    /** Search term for the "86 an item" panel. */
    public string $eightySixSearch = '';

    /** @var list<int> */
    public array $seen = [];

    public static function getNavigationLabel(): string
    {
        return __('Kitchen screen');
    }

    public static function canAccess(): bool
    {
        return RestaurantResource::moduleOn('pos') && (auth()->user()?->can('kds.use') ?? false);
    }

    public function mount(): void
    {
        $this->branch ??= Branch::query()->where('is_default', true)->value('id');
        $this->late ??= ($this->delay() ?: 15); // Default late-after threshold = 15 min when nothing is saved for the device.
        $this->seen = $this->orders()->modelKeys();
    }

    public function getTitle(): string
    {
        return __('Kitchen screen');
    }

    public function branchModel(): Branch
    {
        return Branch::query()->findOrFail($this->branch);
    }

    /** The configured late-after threshold (minutes). */
    public function delay(): int
    {
        return (int) app(TenantSettings::class)->get('kds.delay_minutes', $this->branchModel());
    }

    /** The active late threshold: the toolbar choice, else the setting, else 15. */
    public function lateMinutes(): int
    {
        return $this->late ?? ($this->delay() ?: 15);
    }

    /** Hours of history shown on the board. Active tickets older than 12h are hidden unless asked for. */
    private function windowHours(): int
    {
        return $this->showStale ? 24 : 12;
    }

    /**
     * Online channels whose orders wait in the POS "Incoming" accept queue (or for payment)
     * before the kitchen cooks them. Staff-entered POS orders go straight to the board.
     *
     * @var list<OrderChannel>
     */
    private const NEEDS_ACCEPT = [OrderChannel::Website, OrderChannel::Api, OrderChannel::TableQr];

    /** Apply the station choice to an items query: a named station, "unassigned", or all. */
    private function stationItems($q)
    {
        return match (true) {
            $this->station === '__none__' => $q->whereNull('kitchen_station'),
            filled($this->station) => $q->where('kitchen_station', $this->station),
            default => $q,
        };
    }

    /** Kitchen-confirmed: a POS order, one already accepted (past New), or a paid order. */
    private function confirmedFor(Builder $q): Builder
    {
        return $q->where(fn (Builder $w) => $w
            ->whereNotIn('channel', self::NEEDS_ACCEPT)
            ->orWhere('status', '!=', OrderStatus::New)
            ->orWhere('payment_status', PaymentStatus::Paid));
    }

    /**
     * The single source of truth for what the kitchen sees: this branch, within the time window,
     * with at least one item for the chosen station, and kitchen-confirmed. counts(), orders() and
     * the board all build on this, so a count can never show a ticket the board hides.
     */
    private function kitchenQuery(): Builder
    {
        return $this->confirmedFor(
            Order::query()
                ->where('branch_id', $this->branch)
                ->where('placed_at', '>=', now()->subHours($this->windowHours()))
                ->whereHas('items', fn (Builder $i) => $this->stationItems($i))
        );
    }

    /** @return Collection<int, Order> */
    public function orders(): Collection
    {
        $statuses = match ($this->tab) {
            'new' => [OrderStatus::New],
            'preparing' => [OrderStatus::Accepted, OrderStatus::Preparing],
            'ready' => [OrderStatus::Ready],
            'delayed' => [OrderStatus::New, OrderStatus::Accepted, OrderStatus::Preparing],
            'completed' => [OrderStatus::Completed],
            default => [OrderStatus::New, OrderStatus::Accepted, OrderStatus::Preparing, OrderStatus::Ready],
        };

        $orders = $this->kitchenQuery()
            ->with(['items' => fn ($q) => $this->stationItems($q)->with('addons')])
            ->whereIn('status', $statuses)
            // The Delayed tab shows only late tickets, matching counts()['late'].
            ->when($this->tab === 'delayed', fn ($q) => $q->where('placed_at', '<', now()->subMinutes($this->lateMinutes())))
            ->when($this->search !== '', function ($q): void {
                $s = trim($this->search);
                $n = ltrim($s, '#');
                $q->where(function ($w) use ($s, $n): void {
                    $w->where('customer_name', 'like', "%{$s}%");
                    if (is_numeric($n)) {
                        $w->orWhere('daily_number', (int) $n);
                    }
                });
            })
            ->when($this->type !== 'all', fn ($q) => match ($this->type) {
                'dine_in' => $q->where('type', OrderType::DineIn),
                'pickup' => $q->whereIn('type', [OrderType::Pickup, OrderType::Collection]),
                'delivery' => $q->where('type', OrderType::Delivery),
                'qr' => $q->where('channel', OrderChannel::TableQr),
                'online' => $q->whereIn('channel', [OrderChannel::Website, OrderChannel::Api]),
                default => $q,
            })
            ->orderBy('placed_at')
            ->limit($this->tab === 'completed' ? 30 : 60)
            ->get();

        return $this->applySort($orders);
    }

    /** Priority: delayed first, then New, Preparing, Ready; oldest first within each group. */
    private function applySort(Collection $orders): Collection
    {
        if ($this->sort === 'newest') {
            return $orders->sortByDesc('placed_at')->values();
        }
        if ($this->sort === 'oldest') {
            return $orders->sortBy('placed_at')->values();
        }

        $late = now()->subMinutes($this->lateMinutes());
        $rank = fn (Order $o): int => match (true) {
            $o->placed_at < $late && ! in_array($o->status, [OrderStatus::Ready, OrderStatus::Completed], true) => 0,
            $o->status === OrderStatus::New => 1,
            in_array($o->status, [OrderStatus::Accepted, OrderStatus::Preparing], true) => 2,
            default => 3,
        };

        return $orders->sortBy([fn ($a, $b) => $rank($a) <=> $rank($b), fn ($a, $b) => $a->placed_at <=> $b->placed_at])->values();
    }

    /**
     * Per-tab counts over the same kitchenQuery() the board uses, so for the current station every
     * count equals the number of cards its tab renders (with no search/type narrowing).
     *
     * @return array<string, int>
     */
    public function counts(): array
    {
        $base = $this->kitchenQuery();

        return [
            'new' => (clone $base)->where('status', OrderStatus::New)->count(),
            'preparing' => (clone $base)->whereIn('status', [OrderStatus::Accepted, OrderStatus::Preparing])->count(),
            'ready' => (clone $base)->where('status', OrderStatus::Ready)->count(),
            'completed' => (clone $base)->where('status', OrderStatus::Completed)->count(),
            'late' => (clone $base)->whereIn('status', [OrderStatus::New, OrderStatus::Accepted, OrderStatus::Preparing])->where('placed_at', '<', now()->subMinutes($this->lateMinutes()))->count(),
        ];
    }

    /** Real kitchen tickets just past the 12h window (and inside the 24h "Show" window), hidden by default. */
    public function staleCount(): int
    {
        if ($this->showStale) {
            return 0;
        }

        return $this->confirmedFor(
            Order::query()->where('branch_id', $this->branch)
                ->whereIn('status', [OrderStatus::New, OrderStatus::Accepted, OrderStatus::Preparing, OrderStatus::Ready])
                ->whereHas('items', fn (Builder $i) => $this->stationItems($i))
        )->where('placed_at', '<', now()->subHours(12))->where('placed_at', '>=', now()->subHours(24))->count();
    }

    /** @return list<string> */
    public function stations(): array
    {
        return OrderItem::query()->whereNotNull('kitchen_station')->distinct()->orderBy('kitchen_station')->pluck('kitchen_station')->all();
    }

    /** Polled every 5 seconds. A new ticket rings the Phase 3 new-order cue. */
    public function refreshTickets(): void
    {
        $ids = $this->orders()->modelKeys();
        if (array_diff($ids, $this->seen) !== [] && (bool) app(TenantSettings::class)->get('kds.sound', $this->branchModel())) {
            $this->dispatch('order-new');
        }
        $this->seen = $ids;
    }

    public function itemStatus(int $itemId, string $status): void
    {
        abort_unless(auth()->user()?->can('kds.bump') && in_array($status, ['new', 'preparing', 'ready'], true), 403);
        $item = OrderItem::query()->findOrFail($itemId);
        $order = Order::query()->where('branch_id', $this->branch)->findOrFail($item->order_id);

        $item->forceFill(['kitchen_status' => $status, 'started_at' => $item->started_at ?? ($status !== 'new' ? now() : null), 'prepared_at' => $status === 'ready' ? now() : null])->save();
        $this->advance($order);
        KitchenItemChanged::dispatch($order);
    }

    /** Footer "Start all items": move this ticket's new items (for the selected station) to preparing. */
    public function startAll(int $orderId): void
    {
        abort_unless(auth()->user()?->can('kds.bump'), 403);
        $order = Order::query()->where('branch_id', $this->branch)->findOrFail($orderId);

        $order->items()->where('kitchen_status', 'new')
            ->when($this->station, fn ($q) => $q->where('kitchen_station', $this->station))
            ->update(['kitchen_status' => 'preparing', 'started_at' => now()]);
        $this->advance($order);
        KitchenItemChanged::dispatch($order);
    }

    public function bump(int $orderId): void
    {
        abort_unless(auth()->user()?->can('kds.bump'), 403);
        $order = Order::query()->where('branch_id', $this->branch)->findOrFail($orderId);

        if ($order->status === OrderStatus::Ready) {
            app(ChangeOrderStatus::class)->handle($order, OrderStatus::Completed, auth()->user());

            return;
        }

        $order->items()->update(['kitchen_status' => 'ready', 'prepared_at' => now()]);
        $this->advance($order);
    }

    /** Undo a mistaken bump: a completed ticket goes back to Ready so the kitchen can re-plate it. */
    public function recall(int $orderId): void
    {
        abort_unless(auth()->user()?->can('kds.bump'), 403);
        $order = Order::query()->where('branch_id', $this->branch)->findOrFail($orderId);

        if ($order->status === OrderStatus::Completed) {
            // Completed → Ready is not a normal forward transition, so set it directly and notify the POS.
            $order->forceFill(['status' => OrderStatus::Ready, 'completed_at' => null])->save();
            KitchenItemChanged::dispatch($order);
        }
    }

    private function advance(Order $order): void
    {
        $order->refresh();
        $items = OrderItem::query()->where('order_id', $order->id)->get();
        $change = app(ChangeOrderStatus::class);

        if ($order->status === OrderStatus::New && $items->contains(fn ($i) => $i->kitchen_status !== 'new')) {
            $order = $change->handle($order, OrderStatus::Accepted, auth()->user());
        }
        if ($order->status === OrderStatus::Accepted && $items->contains(fn ($i) => $i->kitchen_status !== 'new')) {
            $order = $change->handle($order, OrderStatus::Preparing, auth()->user());
        }
        if ($order->status === OrderStatus::New && $items->every(fn ($i) => $i->kitchen_status === 'ready')) {
            $order = $change->handle($change->handle($order, OrderStatus::Accepted, auth()->user()), OrderStatus::Preparing, auth()->user());
        }
        if ($order->status === OrderStatus::Preparing && $items->every(fn ($i) => $i->kitchen_status === 'ready')) {
            $change->handle($order, OrderStatus::Ready, auth()->user());
        }
    }

    /** @return array<int, string> */
    public function branchOptions(): array
    {
        return Branch::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all();
    }

    /** Unread bell count, mirrored from the POS top bar. */
    public function unreadNotifications(): int
    {
        return auth()->user()?->unreadNotifications()->count() ?? 0;
    }

    /** Whether this user may 86 an item (mark it sold out) from the kitchen screen. */
    public function canEightySix(): bool
    {
        return auth()->user()?->can('products.soldout') ?? false;
    }

    /**
     * Items for the "86 an item" panel: active menu items, newest sold-out first, filtered by the
     * panel search. sold_out_until is a per-item flag, so toggling it hides the item everywhere.
     *
     * @return \Illuminate\Support\Collection<int, array{id: int, name: string, sold_out: bool}>
     */
    public function eightySixItems(): \Illuminate\Support\Collection
    {
        if (! $this->canEightySix()) {
            return collect();
        }

        $term = trim($this->eightySixSearch);

        return \App\Models\MenuItem::query()
            ->where('is_active', true)
            ->when($term !== '', fn (Builder $q) => $q->where('search_name', 'like', '%'.\Illuminate\Support\Str::lower($term).'%'))
            ->orderBy('search_name')
            ->limit(200)
            ->get(['id', 'name', 'sold_out_until'])
            ->map(fn (\App\Models\MenuItem $i): array => [
                'id' => $i->id,
                'name' => $i->name,
                'sold_out' => $i->sold_out_until !== null && $i->sold_out_until->isFuture(),
            ])
            // Already-86'd items float to the top so staff can un-86 them quickly.
            ->sortByDesc('sold_out')
            ->values();
    }

    /** Toggle an item sold out until the end of today's business day, or back on sale. */
    public function toggleSoldOut(int $itemId): void
    {
        abort_unless($this->canEightySix(), 403);
        $item = \App\Models\MenuItem::query()->findOrFail($itemId);
        $on = $item->sold_out_until?->isFuture() === true;
        $item->forceFill(['sold_out_until' => $on ? null : \App\Filament\Restaurant\Resources\ProductResource::endOfBusinessDay()])->save();
        activity('menus')->causedBy(auth()->user())->performedOn($item)->event('product.sold_out')
            ->withProperties(['until' => $item->sold_out_until?->toIso8601String()])->log('Sold out changed');
    }
}
