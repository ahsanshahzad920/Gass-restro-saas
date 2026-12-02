<?php

declare(strict_types=1);

namespace App\Filament\Platform\Widgets;

use App\Models\SubscriptionPayment;
use App\Support\Money\Money;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class LatestPayments extends DashboardTable
{
    protected static ?string $permission = 'payments.view_any';

    protected static ?int $sort = 13;

    protected function heading(): string
    {
        return __('Latest payments');
    }

    protected function viewAllUrl(): string
    {
        return url('admin/payments');
    }

    protected function build(Table $table): Table
    {
        return $table->query($this->metrics()->payments()->with(['subscription' => fn ($q) => $q->withoutGlobalScopes(), 'subscription.tenant'])->whereNotNull('paid_at')->latest('paid_at')->limit(10))
            ->columns([
                TextColumn::make('subscription.tenant.name')->label(__('Restaurant'))->description(fn ($record): ?string => $record->subscription?->tenant?->slug),
                TextColumn::make('amount_minor')->label(__('Amount'))->formatStateUsing(fn (SubscriptionPayment $record): string => (new Money($record->amount_minor, $record->currency_code))->format()),
                TextColumn::make('paid_at')->label(__('Paid'))->since(),
            ]);
    }
}
