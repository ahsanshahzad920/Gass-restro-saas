<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Pages\Reports;

use App\Filament\Restaurant\Reports\ReportPage;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\Ingredient;
use App\Models\StockMovement;
use Carbon\CarbonImmutable;

class InventoryReport extends ReportPage
{
    protected static ?string $slug = 'reports/inventory-report';

    protected static ?int $navigationSort = 7;

    public static function title(): string
    {
        return __('Inventory');
    }

    public static function canAccess(): bool
    {
        return parent::canAccess() && RestaurantResource::moduleOn('inventory');
    }

    public function columns(): array
    {
        return ['name' => [__('Ingredient'), 'text'], 'used' => [__('Used by sales'), 'number'], 'wasted' => [__('Wasted'), 'number'], 'received' => [__('Received'), 'number'], 'stock' => [__('In stock now'), 'number'], 'value' => [__('Stock value'), 'money'], 'unit' => [__('Unit'), 'text']];
    }

    public function rows(): array
    {
        $from = CarbonImmutable::parse((string) $this->from)->startOfDay();
        $until = CarbonImmutable::parse((string) $this->until)->addDay()->startOfDay();
        $moves = StockMovement::query()->whereBetween('created_at', [$from, $until])->when($this->branch, fn ($q) => $q->where('branch_id', $this->branch))->get()->groupBy('ingredient_id');

        return Ingredient::query()->with(['unit', 'levels'])->orderBy('name')->get()->map(function ($i) use ($moves) {
            $m = $moves->get($i->id, collect());
            $stock = (float) $i->levels->when($this->branch, fn ($l) => $l->where('branch_id', $this->branch))->sum(fn ($l) => (float) $l->quantity);

            return ['name' => $i->name, 'unit' => $i->unit?->symbol, 'used' => -(float) $m->whereIn('type', ['sale', 'sale_reversal'])->sum(fn ($x) => (float) $x->quantity),
                'wasted' => -(float) $m->where('type', 'waste')->sum(fn ($x) => (float) $x->quantity), 'received' => (float) $m->where('type', 'purchase')->sum(fn ($x) => (float) $x->quantity),
                'stock' => $stock, 'value' => (int) round($stock * $i->cost_minor)];
        })->all();
    }
}
