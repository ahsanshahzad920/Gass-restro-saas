<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Pages\Reports;

use App\Filament\Restaurant\Reports\ReportPage;
use App\Models\OrderTax;

class TaxReport extends ReportPage
{
    protected static ?string $slug = 'reports/tax-report';

    protected static ?int $navigationSort = 5;

    public static function title(): string
    {
        return __('Tax (GST)');
    }

    public function columns(): array
    {
        return ['name' => [__('Tax'), 'text'], 'rate' => [__('Rate'), 'text'], 'included' => [__('In prices'), 'text'], 'taxable' => [__('Sales before tax'), 'money'], 'tax' => [__('Tax'), 'money']];
    }

    public function rows(): array
    {
        return OrderTax::query()->whereIn('order_id', $this->orders()->select('id'))
            ->selectRaw('name, rate, is_inclusive, sum(taxable_minor) as taxable, sum(amount_minor) as tax')->groupBy('name', 'rate', 'is_inclusive')
            ->toBase()->get()->map(fn ($r) => ['name' => $r->name, 'rate' => rtrim(rtrim((string) $r->rate, '0'), '.').'%', 'included' => $r->is_inclusive ? __('Yes') : __('No'), 'taxable' => (int) $r->taxable, 'tax' => (int) $r->tax])->all();
    }
}
