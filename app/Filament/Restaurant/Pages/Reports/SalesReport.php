<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Pages\Reports;

use App\Filament\Restaurant\Reports\ReportPage;

class SalesReport extends ReportPage
{
    protected static ?string $slug = 'reports/sales-report';

    protected static ?int $navigationSort = 1;

    public static function title(): string
    {
        return __('Sales');
    }

    public function columns(): array
    {
        return ['day' => [__('Business day'), 'text'], 'orders' => [__('Orders'), 'number'], 'gross' => [__('Sales'), 'money'], 'discounts' => [__('Discounts'), 'money'],
            'tax' => [__('Tax'), 'money'], 'tips' => [__('Tips'), 'money'], 'refunds' => [__('Refunded'), 'money'], 'net' => [__('Total taken'), 'money'], 'average' => [__('Average ticket'), 'money']];
    }

    public function rows(): array
    {
        return $this->orders()->selectRaw('business_date as day, count(*) as orders, sum(subtotal_minor) as gross, sum(discount_minor) as discounts, sum(tax_minor + tax_included_minor) as tax, sum(tip_minor) as tips, sum(refunded_minor) as refunds, sum(total_minor) as net')
            ->groupBy('business_date')->orderBy('business_date')->toBase()->get()
            ->map(fn ($r) => [...(array) $r, 'average' => $r->orders > 0 ? intdiv((int) $r->net, (int) $r->orders) : 0])->all();
    }

    public function chart(): ?array
    {
        $rows = $this->rows();

        return ['title' => __('Total taken per day'), 'labels' => array_map(fn ($r) => (string) $r['day'], $rows), 'series' => [__('Total taken') => array_map(fn ($r) => (int) $r['net'], $rows)], 'money' => true];
    }
}
