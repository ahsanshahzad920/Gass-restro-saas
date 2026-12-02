<?php

declare(strict_types=1);

namespace App\Filament\Platform\Pages;

use App\Filament\Platform\Concerns\HasPlatformPermission;
use App\Models\Activity;
use App\Models\Tenant;
use App\Models\User;
use App\Support\UserTime;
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
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use UnitEnum;

/** Everything platform staff changed (Platform panel edits, billing actions, impersonation, settings). */
class AuditLog extends Page implements HasTable
{
    use HasPlatformPermission;

    protected static ?string $permission = 'audit_log.view';

    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = 'lucide-scroll-text';

    protected static string|UnitEnum|null $navigationGroup = 'Users & Access';

    protected static ?int $navigationSort = 30;

    protected static ?string $slug = 'audit';

    protected string $view = 'filament.platform.table-page';

    public static function getNavigationLabel(): string
    {
        return __('Audit log');
    }

    public function getTitle(): string
    {
        return __('Audit log');
    }

    /** Link to the record an entry is about, when the Platform panel has a page for it. */
    private static function targetUrl(Activity $a): ?string
    {
        return match ($a->subject_type ? class_basename($a->subject_type) : null) {
            'Tenant' => ($t = Tenant::withTrashed()->find($a->subject_id)) ? url('admin/tenants/'.$t->getRouteKey()) : null,
            'User' => url('admin/users/'.$a->subject_id.'/edit'),
            'Role' => url('admin/roles/'.$a->subject_id.'/edit'),
            'Subscription' => url('admin/subscriptions'),
            'SubscriptionPayment' => url('admin/payments'),
            'WebhookEvent' => url('admin/webhooks'),
            default => null,
        };
    }

    /** before → after per field, or the stored details. */
    private static function diff(Activity $a): HtmlString
    {
        $p = $a->properties?->toArray() ?? [];
        if (isset($p['changes']) && is_array($p['changes'])) {
            $rows = collect($p['changes'])->map(fn ($c, $k): string => '<span class="font-mono text-xs">'.e((string) $k).'</span>: <span class="text-danger-600 line-through">'.e(self::short($c['before'] ?? null)).'</span> → <span class="text-success-700">'.e(self::short($c['after'] ?? null)).'</span>');

            return new HtmlString($rows->implode('<br>').(isset($p['secrets_changed']) ? '<br><em>'.e(__('secret changed: :f', ['f' => implode(', ', $p['secrets_changed'])])).'</em>' : ''));
        }
        if (array_key_exists('before', $p) && array_key_exists('after', $p)) {
            return new HtmlString(e(self::short($p['before'])).' → '.e(self::short($p['after'])).(isset($p['setting']) ? ' <span class="font-mono text-xs">('.e((string) $p['setting']).')</span>' : ''));
        }

        // Anything else: a short key/value list (full JSON in Details).
        $p = collect($p)->except(['attributes'])->all();
        if ($p === []) {
            return new HtmlString('<span class="text-gray-400">—</span>');
        }

        return new HtmlString(collect($p)->take(6)->map(fn ($v, $k): string => '<span class="font-mono text-xs text-gray-500">'.e((string) $k).'</span>: '.e(self::short(is_array($v) && array_is_list($v) ? implode(', ', array_map(fn ($x) => is_scalar($x) ? (string) $x : (string) json_encode($x), $v)) : $v)))->implode('<br>'));
    }

    private static function short(mixed $v): string
    {
        return Str::limit(is_scalar($v) || $v === null ? (string) ($v ?? '∅') : (string) json_encode($v), 60);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(Activity::query()->with('causer')->whereIn('log_name', ['platform', 'billing', 'impersonation', 'restaurants', 'security']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label(__('When'))->dateTime()->sortable()->tooltip(fn (Activity $record): ?string => $record->created_at?->tz(UserTime::zone())->format('M j, Y g:i:s A T')),
                TextColumn::make('causer.name')->label(__('Who'))->placeholder(__('System')),
                TextColumn::make('description')->label(__('What'))->searchable()->wrap(),
                TextColumn::make('event')->label(__('Action'))->badge()->color('gray')->toggleable(),
                TextColumn::make('subject_type')->label(__('Target'))
                    ->formatStateUsing(fn (?string $state, Activity $record): string => $state ? class_basename($state).' #'.$record->subject_id : '—')
                    ->url(fn (Activity $record): ?string => self::targetUrl($record)),
                TextColumn::make('changes')->label(__('Changes'))->wrap()->toggleable()->html()
                    ->state(fn (Activity $record): string => '<div class="max-w-md break-words">'.self::diff($record)->toHtml().'</div>'),
                TextColumn::make('ip')->label('IP')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('user_agent')->label(__('Browser'))->limit(40)->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('log_name')->label(__('Area'))->options(['platform' => __('Platform'), 'billing' => __('Billing'), 'impersonation' => __('Impersonation'), 'restaurants' => __('Restaurants')]),
                SelectFilter::make('causer_id')->label(__('Who'))->options(fn (): array => User::query()->whereHas('platformRoles')->pluck('name', 'id')->all())
                    ->query(fn (Builder $query, array $data) => $data['value'] ? $query->where('causer_type', (new User)->getMorphClass())->where('causer_id', $data['value']) : $query),
                Filter::make('week')->label(__('Last 7 days'))->query(fn (Builder $query) => $query->where('created_at', '>=', now()->subWeek())),
                SelectFilter::make('target')->label(__('Target user'))->searchable()
                    ->options(fn (): array => User::query()->whereHas('platformRoles')->orderBy('name')->pluck('name', 'id')->all())
                    ->query(fn (Builder $query, array $data) => $data['value'] ? $query->where('subject_type', (new User)->getMorphClass())->where('subject_id', $data['value']) : $query),
                SelectFilter::make('role')->label(__('Role'))
                    ->options(fn (): array => Role::query()->where('tenant_id', User::PLATFORM_TEAM)->pluck('name', 'id')->all())
                    ->query(fn (Builder $query, array $data) => $data['value'] ? $query->where('subject_type', (new Role)->getMorphClass())->where('subject_id', $data['value']) : $query),
                SelectFilter::make('subject_type')->label(__('Target type'))
                    ->options(fn (): array => Activity::query()->whereNotNull('subject_type')->distinct()->pluck('subject_type')->mapWithKeys(fn (string $t): array => [$t => class_basename($t)])->all()),
                SelectFilter::make('tenant_id')->label(__('Restaurant'))->searchable()
                    ->options(fn (): array => Tenant::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->query(fn (Builder $query, array $data) => $data['value'] ? $query->where(fn (Builder $q) => $q->where('tenant_id', $data['value'])->orWhere(fn (Builder $s) => $s->where('subject_type', (new Tenant)->getMorphClass())->where('subject_id', $data['value']))) : $query),
                SelectFilter::make('event')->label(__('Action'))->searchable()
                    ->options(fn (): array => Activity::query()->whereNotNull('event')->distinct()->orderBy('event')->limit(300)->pluck('event', 'event')->all()),
                Filter::make('dates')->schema([
                    DatePicker::make('from')->label(__('From')),
                    DatePicker::make('until')->label(__('Until')),
                ])->query(fn (Builder $query, array $data) => $query
                    ->when($data['from'] ?? null, fn (Builder $q, $d) => $q->whereDate('created_at', '>=', $d))
                    ->when($data['until'] ?? null, fn (Builder $q, $d) => $q->whereDate('created_at', '<=', $d))),
            ])
            ->recordActions([
                Action::make('details')->label(__('Details'))->icon('lucide-file-json')->color('gray')->slideOver()->modalSubmitAction(false)->modalCancelActionLabel(__('Close'))
                    ->modalHeading(fn (Activity $record): string => (string) $record->description)
                    ->modalContent(fn (Activity $record): HtmlString => new HtmlString('<pre class="overflow-auto whitespace-pre-wrap break-all rounded-lg bg-gray-50 p-3 text-xs dark:bg-white/5">'.e((string) json_encode($record->properties, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)).'</pre>')),
            ])
            ->headerActions([
                Action::make('export')->label(__('Export CSV'))->icon('lucide-download')
                    ->authorize(fn (): bool => auth()->user()?->canPlatform('reports.export') ?? false)
                    ->action(function () {
                        $rows = $this->getFilteredSortedTableQuery()?->with('causer')->limit(10000)->get() ?? collect();

                        return response()->streamDownload(function () use ($rows): void {
                            $out = fopen('php://output', 'w');
                            fputcsv($out, ['when', 'who', 'action', 'description', 'subject', 'details']);
                            foreach ($rows as $a) {
                                fputcsv($out, [$a->created_at?->toDateTimeString(), $a->causer?->email, $a->event, $a->description, $a->subject_type ? class_basename($a->subject_type).'#'.$a->subject_id : '', json_encode($a->properties)]);
                            }
                            fclose($out);
                        }, 'audit-log-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv']);
                    }),
            ]);
    }
}
