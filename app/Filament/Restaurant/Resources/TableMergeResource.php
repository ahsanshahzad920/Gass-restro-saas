<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Filament\Restaurant\Resources\TableMergeResource\ManageTableMerges;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\DiningTable;
use App\Models\TableMerge;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Merge history. A merge is created from the header; "Split" ends it. */
class TableMergeResource extends RestaurantResource
{
    protected static ?string $model = TableMerge::class;

    protected static string $permission = 'tables';

    protected static ?string $module = 'floors';

    protected static ?string $slug = 'table-merges';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-merge';

    protected static string|UnitEnum|null $navigationGroup = 'Operations';

    protected static ?int $navigationSort = 43;

    public static function getModelLabel(): string
    {
        return __('table merge');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Table merges');
    }

    public static function canCreate(): bool
    {
        return static::allowed('merge');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('merged_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['primaryTable', 'mergedBy']))
            ->columns([
                TextColumn::make('primaryTable.name')->label(__('Main table')),
                TextColumn::make('tables')->label(__('Tables'))->badge()->color('gray')
                    ->state(fn (TableMerge $r): array => DiningTable::query()->whereKey($r->table_ids)->pluck('name')->all()),
                TextColumn::make('mergedBy.name')->label(__('By'))->placeholder('—'),
                TextColumn::make('merged_at')->label(__('Merged'))->dateTime(),
                TextColumn::make('ended_at')->label(__('Split'))->dateTime()->placeholder(__('Still merged')),
            ])
            ->filters([TernaryFilter::make('ended_at')->label(__('Split'))->nullable()->queries(
                true: fn (Builder $q) => $q->whereNotNull('ended_at'),
                false: fn (Builder $q) => $q->whereNull('ended_at'),
            )])
            ->recordActions([
                Action::make('split')->label(__('Split'))->icon('lucide-split')
                    ->visible(fn (TableMerge $r): bool => $r->ended_at === null && static::allowed('merge'))
                    ->requiresConfirmation()
                    ->action(function (TableMerge $r): void {
                        $r->forceFill(['ended_at' => now()])->save();
                        activity('tables')->causedBy(auth()->user())->performedOn($r)->event('tables.split')->log('Tables split');
                        Notification::make()->success()->title(__('Tables split'))->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageTableMerges::route('/')];
    }
}
