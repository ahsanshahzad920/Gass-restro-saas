<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Pages;

use App\Actions\Orders\ChangeOrderStatus;
use App\Enums\OrderStatus;
use App\Events\Orders\KitchenItemChanged;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\Branch;
use App\Models\Order;
use App\Models\OrderItem;
use App\Support\Settings\TenantSettings;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Kitchen screen. Orders from the POS, table QR codes and delivery apps appear here, oldest first.
 * Items move new → preparing → ready; when every item is ready the order is ready. It polls every
 * 5 seconds, so it works without a socket server.
 */
class Kds extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'lucide-chef-hat';

    protected static string|UnitEnum|null $navigationGroup = 'Today';

    protected static ?int $navigationSort = 40;

    protected static ?string $slug = 'kds';

    protected string $view = 'filament.restaurant.kds';

    protected Width|string|null $maxContentWidth = Width::Full;

    #[Url]
    public ?int $branch = null;

    #[Url]
    public ?string $station = null;

    #[Url]
    public string $tab = 'active';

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
        $this->seen = $this->orders()->modelKeys();
    }

    public function branchModel(): Branch
    {
        return Branch::query()->findOrFail($this->branch);
    }

    public function delay(): int
    {
        return (int) app(TenantSettings::class)->get('kds.delay_minutes', $this->branchModel());
    }

    /** @return Collection<int, Order> */
    public function orders(): Collection
    {
        $statuses = match ($this->tab) {
            'new' => [OrderStatus::New],
            'preparing' => [OrderStatus::Accepted, OrderStatus::Preparing],
            'ready' => [OrderStatus::Ready],
            'completed' => [OrderStatus::Completed],
            default => [OrderStatus::New, OrderStatus::Accepted, OrderStatus::Preparing, OrderStatus::Ready],
        };

        return Order::query()
            ->with(['items' => fn ($q) => $q->when($this->station, fn ($q) => $q->where('kitchen_station', $this->station))->with('addons')])
            ->where('branch_id', $this->branch)
            ->whereIn('status', $statuses)
            ->where('placed_at', '>=', now()->subDay())
            ->when($this->station, fn ($q) => $q->whereHas('items', fn ($i) => $i->where('kitchen_station', $this->station)))
            ->orderBy('placed_at')
            ->limit($this->tab === 'completed' ? 30 : 60)
            ->get();
    }

    /** @return array<string, int> */
    public function counts(): array
    {
        $base = Order::query()->where('branch_id', $this->branch)->where('placed_at', '>=', now()->subDay());

        return [
            'new' => (clone $base)->where('status', OrderStatus::New)->count(),
            'preparing' => (clone $base)->whereIn('status', [OrderStatus::Accepted, OrderStatus::Preparing])->count(),
            'ready' => (clone $base)->where('status', OrderStatus::Ready)->count(),
            'late' => (clone $base)->whereIn('status', [OrderStatus::New, OrderStatus::Accepted, OrderStatus::Preparing])->where('placed_at', '<', now()->subMinutes($this->delay()))->count(),
        ];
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
}
