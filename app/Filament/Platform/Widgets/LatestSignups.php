<?php

declare(strict_types=1);

namespace App\Filament\Platform\Widgets;

use App\Models\Tenant;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class LatestSignups extends DashboardTable
{
    protected static ?string $permission = 'tenants.view_any';

    protected static ?int $sort = 10;

    protected function heading(): string
    {
        return __('Latest sign-ups');
    }

    protected function viewAllUrl(): string
    {
        return url('admin/tenants');
    }

    protected function build(Table $table): Table
    {
        return $table->query(Tenant::query()->with('liveSubscription.plan')->whereNotIn('id', $this->metrics()->excludedTenants())->latest()->limit(10))
            ->recordUrl(fn (Tenant $record): string => url('admin/tenants/'.$record->getRouteKey()))
            ->columns([
                TextColumn::make('name')->label(__('Restaurant'))->description(fn (Tenant $record): string => $record->slug),
                TextColumn::make('liveSubscription.plan.name')->label(__('Plan'))->placeholder('—'),
                TextColumn::make('created_at')->label(__('Joined'))->since(),
            ]);
    }
}
