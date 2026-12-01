<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Pages;

use App\Enums\DiningTableStatus;
use App\Enums\OrderStatus;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\Branch;
use App\Models\DiningTable;
use App\Models\Ingredient;
use App\Models\Order;
use App\Models\OrderItem;
use App\Support\Branches\BusinessDay;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;
use UnitEnum;

/** Today at a glance, per branch: sales, orders, average ticket, best sellers, open tables, low stock. */
class Hub extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'lucide-gauge';

    protected static string|UnitEnum|null $navigationGroup = 'Hub';

    protected static ?int $navigationSort = 0;

    protected static ?string $slug = 'hub';

    protected string $view = 'filament.restaurant.hub';

    #[Url]
    public ?int $branch = null;

    public static function getNavigationLabel(): string
    {
        return __('Hub');
    }

    public function getTitle(): string
    {
        return __('Today');
    }

    public static function canAccess(): bool
    {
        return RestaurantResource::moduleOn('reports') && (auth()->user()?->can('hub.view') ?? false);
    }

    public function mount(): void
    {
        $this->branch ??= Branch::query()->where('is_default', true)->value('id');
    }

    public function branchModel(): Branch
    {
        return Branch::query()->findOrFail($this->branch);
    }

    /** @return array<int, string> */
    public function branchOptions(): array
    {
        return Branch::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all();
    }

    /** @return Builder<Order> */
    private function day(string $date): Builder
    {
        return Order::query()->where('branch_id', $this->branch)->where('business_date', $date)->where('status', '!=', OrderStatus::Cancelled);
    }

    /** @return array<string, mixed> */
    public function kpis(): array
    {
        $today = BusinessDay::of($this->branchModel());
        $orders = $this->day($today->toDateString());
        $count = (clone $orders)->count();
        $sales = (int) (clone $orders)->sum('total_minor');
        $lastWeek = $this->day($today->subWeek()->toDateString());
        $lastSales = (int) (clone $lastWeek)->sum('total_minor');

        $days = collect(range(6, 0))->map(fn (int $back) => $today->subDays($back));
        $byDay = Order::query()->where('branch_id', $this->branch)->where('status', '!=', OrderStatus::Cancelled)
            ->whereBetween('business_date', [$days->first()->toDateString(), $today->toDateString()])
            ->selectRaw('business_date, sum(total_minor) as total')->groupBy('business_date')->pluck('total', 'business_date');

        return [
            'business_day' => $today,
            'sales' => $sales,
            'orders' => $count,
            'average' => $count > 0 ? intdiv($sales, $count) : 0,
            'vs_last_week' => $lastSales > 0 ? (int) round(($sales - $lastSales) / $lastSales * 100) : null,
            'open_orders' => (clone $orders)->whereNotIn('status', [OrderStatus::Completed])->count(),
            'open_tables' => DiningTable::query()->where('branch_id', $this->branch)->where('status', DiningTableStatus::Occupied)->count(),
            'tables' => DiningTable::query()->where('branch_id', $this->branch)->where('is_active', true)->count(),
            'low_stock' => RestaurantResource::moduleOn('inventory')
                ? Ingredient::query()->where('reorder_level', '>', 0)->whereHas('levels', fn ($l) => $l->where('branch_id', $this->branch)->whereColumn('stock_levels.quantity', '<=', 'ingredients.reorder_level'))->pluck('name')->all()
                : [],
            'top' => OrderItem::query()->whereIn('order_id', (clone $orders)->select('id'))->selectRaw('name, sum(quantity) as qty, sum(total_minor) as revenue')
                ->groupBy('name')->orderByDesc('qty')->limit(5)->toBase()->get()->map(fn ($r) => (array) $r)->all(),
            'week_labels' => $days->map(fn ($d) => $d->format('D j'))->all(),
            'week_sales' => $days->map(fn ($d) => (int) ($byDay[$d->toDateString()] ?? 0))->all(),
        ];
    }
}
