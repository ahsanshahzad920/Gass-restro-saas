<?php

declare(strict_types=1);

namespace App\Filament\Platform\Widgets;

use App\Enums\WebhookStatus;
use App\Models\WebhookEvent;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class FailedWebhooks extends DashboardTable
{
    protected static ?string $permission = 'system_health.view';

    protected static ?int $sort = 14;

    protected function heading(): string
    {
        return __('Recent failed webhooks');
    }

    protected function viewAllUrl(): string
    {
        return url('admin/webhooks').'?'.http_build_query(['tableFilters' => ['status' => ['value' => 'failed']]]);
    }

    protected function build(Table $table): Table
    {
        return $table->query(WebhookEvent::query()->where('status', WebhookStatus::Failed)->latest('id')->limit(10))
            ->columns([
                TextColumn::make('gateway')->label(__('Gateway'))->formatStateUsing(fn (WebhookEvent $record): string => $record->gateway->name),
                TextColumn::make('event_type')->label(__('Event'))->limit(30),
                TextColumn::make('created_at')->label(__('Received'))->since(),
            ]);
    }
}
