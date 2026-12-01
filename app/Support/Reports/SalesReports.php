<?php

declare(strict_types=1);

namespace App\Support\Reports;

use App\Enums\PaymentStatus;
use App\Models\Branch;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\OrderItem;
use App\Models\OrderPayment;
use App\Models\OrderTax;
use App\Models\User;

final class SalesReports
{
    /** @return list<Report> */
    public static function all(): array
    {
        $g = 'sales';

        return [
            new Report('sales', $g, __('Sales'), [
                'day' => [__('Business day'), 'text'], 'orders' => [__('Orders'), 'number'], 'gross' => [__('Sales'), 'money'], 'discounts' => [__('Discounts'), 'money'],
                'tax' => [__('Tax'), 'money'], 'tips' => [__('Tips'), 'money'], 'refunds' => [__('Refunded'), 'money'], 'net' => [__('Total taken'), 'money'], 'average' => [__('Average ticket'), 'money'],
            ], fn (ReportFilters $f): array => $f->orders()->selectRaw('business_date as day, count(*) as orders, sum(subtotal_minor) as gross, sum(discount_minor) as discounts, sum(tax_minor + tax_included_minor) as tax, sum(tip_minor) as tips, sum(refunded_minor) as refunds, sum(total_minor) as net')
                ->groupBy('business_date')->orderBy('business_date')->toBase()->get()->map(fn ($r) => [...(array) $r, 'average' => $r->orders ? intdiv((int) $r->net, (int) $r->orders) : 0])->all(),
                Report::bars('day', 'net', 'Total taken', true)),

            new Report('products', $g, __('Products'), ['name' => [__('Product'), 'text'], 'category' => [__('Category'), 'text'], 'quantity' => [__('Sold'), 'number'], 'revenue' => [__('Sales'), 'money']],
                fn (ReportFilters $f): array => OrderItem::query()->whereIn('order_id', $f->orders()->select('id'))->selectRaw('name, category_name as category, sum(quantity) as quantity, sum(total_minor) as revenue')
                    ->groupBy('name', 'category_name')->orderByDesc('revenue')->toBase()->get()->map(fn ($r) => (array) $r)->all(),
                Report::bars('name', 'quantity', 'Sold', false, 10)),

            new Report('categories', $g, __('Categories'), ['category' => [__('Category'), 'text'], 'quantity' => [__('Items sold'), 'number'], 'revenue' => [__('Sales'), 'money']],
                fn (ReportFilters $f): array => OrderItem::query()->whereIn('order_id', $f->orders()->select('id'))->selectRaw("coalesce(category_name, '—') as category, sum(quantity) as quantity, sum(total_minor) as revenue")
                    ->groupBy('category_name')->orderByDesc('revenue')->toBase()->get()->map(fn ($r) => (array) $r)->all()),

            new Report('by_creator', $g, __('Sales by creator'), ['name' => [__('Staff'), 'text'], 'orders' => [__('Orders'), 'number'], 'sales' => [__('Sales'), 'money'], 'average' => [__('Average ticket'), 'money']],
                fn (ReportFilters $f): array => $f->orders()->selectRaw('created_by_id, count(*) as orders, sum(total_minor) as sales')->groupBy('created_by_id')->orderByDesc('sales')->toBase()->get()
                    ->map(fn ($r) => ['name' => $r->created_by_id ? (string) User::query()->whereKey($r->created_by_id)->value('name') : __('Online and delivery apps'), 'orders' => (int) $r->orders, 'sales' => (int) $r->sales, 'average' => $r->orders ? intdiv((int) $r->sales, (int) $r->orders) : 0])->all()),

            new Report('by_cashier', $g, __('Sales by cashier'), ['name' => [__('Cashier'), 'text'], 'payments' => [__('Payments'), 'number'], 'cash' => [__('Cash'), 'money'], 'card' => [__('Card'), 'money'], 'other' => [__('Other'), 'money'], 'total' => [__('Total taken'), 'money']],
                fn (ReportFilters $f): array => OrderPayment::query()->whereIn('order_id', $f->orders()->select('id'))->where('status', PaymentStatus::Paid)->get()
                    ->groupBy(fn ($p) => (int) ($p->meta['by'] ?? 0))->map(fn ($rows, $by) => [
                        'name' => $by ? (string) User::query()->whereKey($by)->value('name') : __('Not recorded'), 'payments' => $rows->count(),
                        'cash' => (int) $rows->where('method', 'cash')->sum('amount_minor'), 'card' => (int) $rows->where('method', 'card')->sum('amount_minor'),
                        'other' => (int) $rows->whereNotIn('method', ['cash', 'card'])->sum('amount_minor'), 'total' => (int) $rows->sum('amount_minor'),
                    ])->sortByDesc('total')->values()->all()),

            new Report('tax', $g, __('Tax (GST)'), ['name' => [__('Tax'), 'text'], 'rate' => [__('Rate'), 'text'], 'included' => [__('In prices'), 'text'], 'taxable' => [__('Sales before tax'), 'money'], 'tax' => [__('Tax'), 'money']],
                fn (ReportFilters $f): array => OrderTax::query()->whereIn('order_id', $f->orders()->select('id'))->selectRaw('name, rate, is_inclusive, sum(taxable_minor) as taxable, sum(amount_minor) as tax')->groupBy('name', 'rate', 'is_inclusive')
                    ->toBase()->get()->map(fn ($r) => ['name' => $r->name, 'rate' => rtrim(rtrim((string) $r->rate, '0'), '.').'%', 'included' => $r->is_inclusive ? __('Yes') : __('No'), 'taxable' => (int) $r->taxable, 'tax' => (int) $r->tax])->all()),

            new Report('product_tax', $g, __('Product tax'), ['name' => [__('Product'), 'text'], 'rate' => [__('Rate'), 'text'], 'quantity' => [__('Sold'), 'number'], 'sales' => [__('Sales'), 'money'], 'tax' => [__('Tax'), 'money']],
                fn (ReportFilters $f): array => OrderItem::query()->whereIn('order_id', $f->orders()->select('id'))->selectRaw('name, tax_rate, sum(quantity) as quantity, sum(total_minor) as sales, sum(tax_minor) as tax')
                    ->groupBy('name', 'tax_rate')->orderByDesc('tax')->toBase()->get()->map(fn ($r) => ['name' => $r->name, 'rate' => rtrim(rtrim((string) $r->tax_rate, '0'), '.').'%', 'quantity' => (int) $r->quantity, 'sales' => (int) $r->sales, 'tax' => (int) $r->tax])->all()),

            new Report('branch_performance', $g, __('Branch performance'), ['branch' => [__('Branch'), 'text'], 'orders' => [__('Orders'), 'number'], 'sales' => [__('Sales'), 'money'], 'average' => [__('Average ticket'), 'money'], 'discounts' => [__('Discounts'), 'money']],
                fn (ReportFilters $f): array => $f->orders()->selectRaw('branch_id, count(*) as orders, sum(total_minor) as sales, sum(discount_minor) as discounts')->groupBy('branch_id')->orderByDesc('sales')->toBase()->get()
                    ->map(fn ($r) => ['branch' => (string) Branch::query()->whereKey($r->branch_id)->value('name'), 'orders' => (int) $r->orders, 'sales' => (int) $r->sales, 'average' => $r->orders ? intdiv((int) $r->sales, (int) $r->orders) : 0, 'discounts' => (int) $r->discounts])->all(),
                Report::bars('branch', 'sales', 'Sales', true)),

            new Report('payments', $g, __('Payments'), ['method' => [__('Method'), 'text'], 'count' => [__('Payments'), 'number'], 'amount' => [__('Taken'), 'money'], 'refunded' => [__('Refunded'), 'money']],
                fn (ReportFilters $f): array => OrderPayment::query()->whereIn('order_id', $f->orders()->select('id'))->where('status', PaymentStatus::Paid)->withSum('refunds', 'amount_minor')->get()->groupBy('method')
                    ->map(fn ($p, $m) => ['method' => __(ucfirst(str_replace('_', ' ', (string) $m))), 'count' => $p->count(), 'amount' => (int) $p->sum('amount_minor'), 'refunded' => (int) $p->sum('refunds_sum_amount_minor')])->values()->all()),

            new Report('discounts', $g, __('Discounts & vouchers'), ['name' => [__('Offer'), 'text'], 'kind' => [__('Kind'), 'text'], 'uses' => [__('Uses'), 'number'], 'discount' => [__('Discount given'), 'money']],
                fn (ReportFilters $f): array => CouponRedemption::query()->whereIn('order_id', $f->orders()->select('id'))->selectRaw('coupon_id, count(*) as uses, sum(discount_minor) as discount')->groupBy('coupon_id')->orderByDesc('discount')->toBase()->get()
                    ->map(function ($r) {
                        $c = Coupon::withTrashed()->find($r->coupon_id);

                        return ['name' => $c?->getAttribute('name') ?: $c?->code, 'kind' => __(ucfirst((string) $c?->getAttribute('kind'))), 'uses' => (int) $r->uses, 'discount' => (int) $r->discount];
                    })->all()),
        ];
    }
}
