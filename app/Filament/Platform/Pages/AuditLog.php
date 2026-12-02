<?php

declare(strict_types=1);

namespace App\Filament\Platform\Pages;

use App\Models\Activity;
use App\Models\User;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Js;
use UnitEnum;

/** Everything platform staff changed (Platform panel edits, billing actions, impersonation, settings). */
class AuditLog extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = 'lucide-scroll-text';

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected static ?int $navigationSort = 30;

    protected static ?string $slug = 'audit';

    protected string $view = 'filament.platform.table-page';

    public static function canAccess(): bool
    {
        return auth()->user()?->canPlatform('audit') ?? false;
    }

    public static function getNavigationLabel(): string
    {
        return __('Audit log');
    }

    public function getTitle(): string
    {
        return __('Audit log');
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(Activity::query()->with('causer')->whereIn('log_name', ['platform', 'billing', 'impersonation', 'restaurants']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label(__('When'))->dateTime()->sortable(),
                TextColumn::make('causer.name')->label(__('Who'))->placeholder(__('System')),
                TextColumn::make('description')->label(__('What'))->searchable()->wrap(),
                TextColumn::make('subject_type')->label(__('Record'))->formatStateUsing(fn (?string $state, Activity $record): string => $state ? class_basename($state).' #'.$record->subject_id : '—'),
                TextColumn::make('properties')->label(__('Details'))->limit(80)->wrap()
                    ->formatStateUsing(fn ($state): string => is_string($state) ? $state : (string) Js::encode($state))->toggleable(),
            ])
            ->filters([
                SelectFilter::make('log_name')->label(__('Area'))->options(['platform' => __('Platform'), 'billing' => __('Billing'), 'impersonation' => __('Impersonation'), 'restaurants' => __('Restaurants')]),
                SelectFilter::make('causer_id')->label(__('Who'))->options(fn (): array => User::query()->whereHas('platformRoles')->pluck('name', 'id')->all())
                    ->query(fn (Builder $query, array $data) => $data['value'] ? $query->where('causer_type', (new User)->getMorphClass())->where('causer_id', $data['value']) : $query),
                Filter::make('week')->label(__('Last 7 days'))->query(fn (Builder $query) => $query->where('created_at', '>=', now()->subWeek())),
            ]);
    }
}
