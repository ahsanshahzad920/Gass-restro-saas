<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Pages\Reports;

use App\Filament\Restaurant\Reports\ReportPage;
use App\Models\OrderItem;

class CategoriesReport extends ReportPage
{
    protected static ?string $slug = 'reports/categories-report';

    protected static ?int $navigationSort = 3;

    public static function title(): string
    {
        return __('Categories');
    }

    public function columns(): array
    {
        return ['category' => [__('Category'), 'text'], 'quantity' => [__('Items sold'), 'number'], 'revenue' => [__('Sales'), 'money']];
    }

    public function rows(): array
    {
        return OrderItem::query()->whereIn('order_id', $this->orders()->select('id'))
            ->selectRaw("coalesce(category_name, '—') as category, sum(quantity) as quantity, sum(total_minor) as revenue")->groupBy('category_name')
            ->orderByDesc('revenue')->toBase()->get()->map(fn ($r) => (array) $r)->all();
    }
}
