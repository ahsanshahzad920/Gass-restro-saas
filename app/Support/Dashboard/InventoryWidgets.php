<?php

declare(strict_types=1);

namespace App\Support\Dashboard;

use App\Filament\Restaurant\Concerns\Money;
use App\Models\Ingredient;
use App\Models\Purchase;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\Supplier;
use Illuminate\Database\Eloquent\Builder;

/** Inventory overview: value, low stock, spend, waste, fast movers, movements and suppliers. */
final class InventoryWidgets
{
    /** @return Builder<StockMovement> */
    private static function moves(DashboardFilters $f): Builder
    {
        return StockMovement::query()->whereIn('branch_id', $f->branchIds)->whereBetween('created_at', [$f->from->startOfDay(), $f->until->endOfDay()]);
    }

    private static function spend(DashboardFilters $f): int
    {
        return (int) Purchase::query()->where('status', 'received')->whereIn('branch_id', $f->branchIds)
            ->whereBetween('received_at', [$f->from->startOfDay(), $f->until->endOfDay()])->sum('total_minor');
    }

    private static function wasteRate(DashboardFilters $f): float
    {
        $value = fn (string $type) => (float) self::moves($f)->where('type', $type)->get()->sum(fn ($m) => abs((float) $m->quantity) * (int) $m->unit_cost_minor);
        $waste = $value('waste');
        $used = $value('sale') + $waste;

        return $used > 0 ? round($waste / $used * 100, 1) : 0.0;
    }

    /** @return list<Widget> */
    public static function all(): array
    {
        return [
            new Widget('inventory_value', __('Inventory value'), 'kpi', fn (DashboardFilters $f): array => [
                'value' => (int) round(StockLevel::query()->with('ingredient')->whereIn('branch_id', $f->branchIds)->get()->sum(fn ($l) => max(0, (float) $l->quantity) * (int) ($l->ingredient->cost_minor ?? 0))),
                'previous' => null, 'format' => 'money', 'hint' => __('Stock on hand × cost'),
            ], 1, true),
            new Widget('low_stock_items', __('Low stock items'), 'kpi', fn (DashboardFilters $f): array => [
                'value' => count(self::lowRows($f)), 'previous' => null, 'format' => 'number', 'hint' => __('At or below the reorder level'),
            ], 1, true),
            new Widget('negative_stock', __('Negative stock'), 'kpi', fn (DashboardFilters $f): array => [
                'value' => StockLevel::query()->whereIn('branch_id', $f->branchIds)->where('quantity', '<', 0)->count(),
                'previous' => null, 'format' => 'number', 'hint' => __('Oversold — more used than received'),
            ], 1, true),
            new Widget('purchase_spend', __('Purchase spend'), 'kpi', fn (DashboardFilters $f): array => ['value' => self::spend($f), 'previous' => self::spend($f->previous()), 'format' => 'money'], 1, true),
            new Widget('waste_rate', __('Waste rate'), 'kpi', fn (DashboardFilters $f): array => ['value' => self::wasteRate($f), 'previous' => self::wasteRate($f->previous()), 'format' => 'percent', 'lower_is_better' => true], 1, true),
            new Widget('fast_moving', __('Fast-moving ingredients'), 'list', fn (DashboardFilters $f): array => [
                'rows' => self::moves($f)->where('type', 'sale')->with('ingredient.unit')->get()->groupBy('ingredient_id')
                    ->map(fn ($rows) => [$rows->first()->ingredient->name ?? '?', abs((float) $rows->sum(fn ($m) => (float) $m->quantity)), $rows->first()->ingredient?->unit?->symbol])
                    ->sortByDesc(1)->take(10)->map(fn ($r) => [$r[0], rtrim(rtrim(number_format($r[1], 1, '.', ''), '0'), '.').' '.$r[2]])->values()->all(),
            ], 2, true),
            new Widget('stock_movements', __('Stock movements'), 'bars', fn (DashboardFilters $f): array => self::movementChart($f), 2, true),
            new Widget('top_suppliers', __('Top suppliers by spend'), 'list', fn (DashboardFilters $f): array => [
                'rows' => Purchase::query()->where('status', 'received')->whereIn('branch_id', $f->branchIds)->whereBetween('received_at', [$f->from->startOfDay(), $f->until->endOfDay()])
                    ->selectRaw('supplier_id, sum(total_minor) as t')->groupBy('supplier_id')->orderByDesc('t')->limit(8)->toBase()->get()
                    ->map(fn ($r) => [(string) Supplier::withTrashed()->whereKey($r->supplier_id)->value('name'), Money::format((int) $r->t)])->all(),
                'empty' => __('No deliveries received in this period.'),
            ], 1, true),
            new Widget('low_stock_list', __('Low stock'), 'list', fn (DashboardFilters $f): array => ['rows' => self::lowRows($f), 'empty' => __('Nothing is running low.')], 1, true),
            new Widget('oversold_list', __('Oversold ingredients'), 'list', fn (DashboardFilters $f): array => ['rows' => self::negativeRows($f), 'empty' => __('Nothing is oversold.')], 1, true),
        ];
    }

    /** Ingredients whose stock has gone below zero — more used than received, regardless of reorder level. */
    private static function negativeRows(DashboardFilters $f): array
    {
        return StockLevel::query()->with(['ingredient.unit', 'branch'])->whereIn('branch_id', $f->branchIds)->where('quantity', '<', 0)
            ->orderBy('quantity')->get()
            ->map(fn ($l) => [($l->ingredient?->name ?? '?').' · '.$l->branch?->name, rtrim(rtrim((string) $l->quantity, '0'), '.').' '.$l->ingredient?->unit?->symbol])
            ->values()->all();
    }

    /** @return list<array{0: string, 1: string}> */
    private static function lowRows(DashboardFilters $f): array
    {
        return Ingredient::query()->with(['unit', 'levels' => fn ($l) => $l->whereIn('branch_id', $f->branchIds)->with('branch')])->where('reorder_level', '>', 0)->get()
            ->flatMap(fn ($i) => $i->levels->filter(fn ($l) => (float) $l->quantity <= (float) $i->reorder_level)
                ->map(fn ($l) => [$i->name.' · '.$l->branch?->name, rtrim(rtrim((string) $l->quantity, '0'), '.').' / '.rtrim(rtrim((string) $i->reorder_level, '0'), '.').' '.$i->unit?->symbol]))
            ->values()->all();
    }

    /** @return array<string, mixed> Value moved per day, by kind, so different units add up. */
    private static function movementChart(DashboardFilters $f): array
    {
        $kinds = ['received' => ['purchase', 'transfer_in'], 'issued' => ['sale', 'sale_reversal'], 'adjusted' => ['waste', 'adjustment', 'count'], 'transferred' => ['transfer_out']];
        $moves = self::moves($f)->get();
        $labels = [];
        $series = array_fill_keys([__('Received'), __('Issued'), __('Adjusted'), __('Transferred')], []);

        for ($i = 0; $i < min($f->days(), 31); $i++) {
            $day = $f->from->addDays($i)->toDateString();
            $labels[] = $f->from->addDays($i)->format('j M');
            $today = $moves->filter(fn ($m) => $m->created_at?->toDateString() === $day);
            foreach (array_values($kinds) as $k => $types) {
                $series[array_keys($series)[$k]][] = (int) round($today->whereIn('type', $types)->sum(fn ($m) => abs((float) $m->quantity) * (int) $m->unit_cost_minor));
            }
        }

        return ['labels' => $labels, 'series' => $series, 'money' => true];
    }
}
