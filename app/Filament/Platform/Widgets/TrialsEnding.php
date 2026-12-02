<?php

declare(strict_types=1);

namespace App\Filament\Platform\Widgets;

use App\Models\Subscription;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class TrialsEnding extends DashboardTable
{
    protected static ?string $permission = 'subscriptions.view_any';

    protected static ?int $sort = 11;

    protected function heading(): string
    {
        return __('Trials ending in 7 days');
    }

    protected function viewAllUrl(): string
    {
        return url('admin/tenants').'?'.http_build_query(['tableFilters' => ['trial_ending' => ['isActive' => true]]]);
    }

    protected function build(Table $table): Table
    {
        return $table->query($this->metrics()->subs()->with(['tenant', 'plan'])->where('status', 'trialing')->whereBetween('trial_ends_at', [now(), now()->addDays(7)])->orderBy('trial_ends_at')->limit(10))
            ->recordUrl(fn (Subscription $record): ?string => $record->tenant ? url('admin/tenants/'.$record->tenant->getRouteKey()) : null)
            ->columns([
                TextColumn::make('tenant.name')->label(__('Restaurant'))->description(fn ($record): ?string => $record->tenant?->slug),
                TextColumn::make('plan.name')->label(__('Plan')),
                TextColumn::make('trial_ends_at')->label(__('Ends'))->since(),
            ]);
    }
}
