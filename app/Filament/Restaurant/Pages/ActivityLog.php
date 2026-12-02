<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Pages;

use App\Models\Activity;
use App\Models\Membership;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use UnitEnum;

/** Who changed what, with before and after. Read-only: nothing here can be edited or deleted. */
class ActivityLog extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = 'lucide-scroll-text';

    protected static string|UnitEnum|null $navigationGroup = 'Team & Settings';

    protected static ?int $navigationSort = 30;

    protected static ?string $slug = 'activity';

    protected string $view = 'filament.restaurant.table-page';

    public static function getNavigationLabel(): string
    {
        return __('Activity log');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('activity.view') ?? false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => Activity::query()->with('causer')->where('tenant_id', tenant()?->getTenantKey()))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label(__('When'))->dateTime()->sortable(),
                TextColumn::make('causer.name')->label(__('Who'))->placeholder(__('System')),
                TextColumn::make('log_name')->label(__('Area'))->badge()->color('gray'),
                TextColumn::make('description')->label(__('What'))->wrap(),
                TextColumn::make('subject_type')->label(__('Record'))
                    ->formatStateUsing(fn (?string $state, Activity $record): string => $state === null ? '—' : class_basename($state).' #'.$record->subject_id),
            ])
            ->filters([
                SelectFilter::make('causer_id')->label(__('Who'))->searchable()
                    ->options(fn (): array => User::query()->whereIn('id', Membership::query()->select('user_id'))->orderBy('name')->pluck('name', 'id')->all()),
                SelectFilter::make('log_name')->label(__('Area'))
                    ->options(fn (): array => Activity::query()->where('tenant_id', tenant()?->getTenantKey())->distinct()->orderBy('log_name')->pluck('log_name', 'log_name')->filter()->all()),
                SelectFilter::make('subject_type')->label(__('Record type'))
                    ->options(fn (): array => Activity::query()->where('tenant_id', tenant()?->getTenantKey())->whereNotNull('subject_type')->distinct()->pluck('subject_type')
                        ->mapWithKeys(fn (string $type): array => [$type => class_basename($type)])->all()),
                Filter::make('dates')->schema([
                    DatePicker::make('from')->label(__('From')),
                    DatePicker::make('until')->label(__('Until')),
                ])->query(fn (Builder $query, array $data): Builder => $query
                    ->when($data['from'] ?? null, fn (Builder $q, $d) => $q->whereDate('created_at', '>=', $d))
                    ->when($data['until'] ?? null, fn (Builder $q, $d) => $q->whereDate('created_at', '<=', $d))),
            ])
            ->recordActions([
                Action::make('changes')->label(__('Changes'))->icon('lucide-diff')->modalSubmitAction(false)
                    ->modalContent(fn (Activity $record): HtmlString => new HtmlString(view('filament.restaurant.activity-diff', ['rows' => self::diff($record)])->render())),
            ]);
    }

    /** @return list<array{field: string, before: string, after: string}> */
    public static function diff(Activity $activity): array
    {
        // Model changes are kept in attribute_changes; hand-written entries keep theirs in properties.
        $properties = $activity->properties?->toArray() ?? [];
        $changes = $activity->attribute_changes?->toArray() ?? [];
        $old = (array) ($changes['old'] ?? $properties['old'] ?? []);
        $new = (array) ($changes['attributes'] ?? $properties['attributes'] ?? []);
        $rows = [];

        foreach (array_unique([...array_keys($old), ...array_keys($new)]) as $field) {
            $rows[] = ['field' => (string) $field, 'before' => self::show($old[$field] ?? null), 'after' => self::show($new[$field] ?? null)];
        }

        foreach (array_diff_key($properties, ['old' => 1, 'attributes' => 1]) as $field => $value) {
            $rows[] = ['field' => (string) $field, 'before' => '', 'after' => self::show($value)];
        }

        return $rows;
    }

    private static function show(mixed $value): string
    {
        return match (true) {
            $value === null => '—',
            is_bool($value) => $value ? __('yes') : __('no'),
            is_scalar($value) => (string) $value,
            default => (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        };
    }
}
