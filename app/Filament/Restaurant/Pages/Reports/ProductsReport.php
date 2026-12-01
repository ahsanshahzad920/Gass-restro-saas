<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Pages\Reports;

use App\Filament\Restaurant\Reports\ReportPage;
use App\Models\OrderItem;

class ProductsReport extends ReportPage
{
    protected static ?string $slug = 'reports/products-report';

    protected static ?int $navigationSort = 2;

    public static function title(): string
    {
        return __('Products');
    }

    public function columns(): array
    {
        return ['name' => [__('Product'), 'text'], 'category' => [__('Category'), 'text'], 'quantity' => [__('Sold'), 'number'], 'revenue' => [__('Sales'), 'money']];
    }

    public function rows(): array
    {
        return OrderItem::query()->whereIn('order_id', $this->orders()->select('id'))
            ->selectRaw('name, category_name as category, sum(quantity) as quantity, sum(total_minor) as revenue')->groupBy('name', 'category_name')
            ->orderByDesc('revenue')->toBase()->get()->map(fn ($r) => (array) $r)->all();
    }

    public function chart(): ?array
    {
        $rows = array_slice($this->rows(), 0, 8);

        return ['title' => __('Best sellers'), 'labels' => array_map(fn ($r) => (string) $r['name'], $rows), 'series' => [__('Sold') => array_map(fn ($r) => (int) $r['quantity'], $rows)]];
    }
}
