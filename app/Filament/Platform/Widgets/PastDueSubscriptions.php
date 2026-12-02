<?php

declare(strict_types=1);

namespace App\Filament\Platform\Widgets;

use App\Models\Subscription;
use App\Support\Money\Money;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PastDueSubscriptions extends DashboardTable
{
    protected static ?string $permission = 'subscriptions.view_any';

    protected static ?int $sort = 12;

    protected function heading(): string
    {
        return __('Past due');
    }

    protected function viewAllUrl(): string
    {
        return url('admin/subscriptions').'?'.http_build_query(['tableFilters' => ['status' => ['values' => ['past_due']]]]);
    }

    protected function build(Table $table): Table
    {
        return $table->query($this->metrics()->subs()->with(['tenant', 'plan'])->where('status', 'past_due')->orderBy('grace_ends_at')->limit(10))
            ->recordUrl(fn (Subscription $record): ?string => $record->tenant ? url('admin/tenants/'.$record->tenant->getRouteKey()) : null)
            ->columns([
                TextColumn::make('tenant.name')->label(__('Restaurant'))->description(fn ($record): ?string => $record->tenant?->slug),
                TextColumn::make('amount_minor')->label(__('Amount'))->formatStateUsing(fn (Subscription $record): string => (new Money($record->amount_minor, $record->currency_code))->format()),
                TextColumn::make('grace_ends_at')->label(__('Grace ends'))->since()->placeholder('—'),
            ]);
    }
}
