<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Pages\Reports;

use App\Enums\PaymentStatus;
use App\Filament\Restaurant\Reports\ReportPage;
use App\Models\OrderPayment;

class PaymentsReport extends ReportPage
{
    protected static ?string $slug = 'reports/payments-report';

    protected static ?int $navigationSort = 4;

    public static function title(): string
    {
        return __('Payments');
    }

    public function columns(): array
    {
        return ['method' => [__('Method'), 'text'], 'count' => [__('Payments'), 'number'], 'amount' => [__('Taken'), 'money'], 'refunded' => [__('Refunded'), 'money']];
    }

    public function rows(): array
    {
        return OrderPayment::query()->whereIn('order_id', $this->orders()->select('id'))->where('status', PaymentStatus::Paid)
            ->withSum('refunds', 'amount_minor')->get()->groupBy('method')
            ->map(fn ($payments, $method) => ['method' => __(ucfirst(str_replace('_', ' ', (string) $method))), 'count' => $payments->count(), 'amount' => (int) $payments->sum('amount_minor'), 'refunded' => (int) $payments->sum('refunds_sum_amount_minor')])
            ->values()->all();
    }
}
