<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources;

use App\Enums\SubscriptionStatus;
use App\Enums\TenantStatus;
use App\Filament\Platform\PlatformResource;
use App\Filament\Platform\Resources\TenantResource\TenantActions;
use App\Models\Plan;
use App\Models\Tenant;
use App\Support\Dashboard\PlatformOverview;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use UnitEnum;

/** Every restaurant: list with filters, a full restaurant page with tabs, manual creation and the actions in TenantActions. */
class TenantResource extends PlatformResource
{
    protected static ?string $model = Tenant::class;

    protected static string $permissionModule = 'tenants';

    protected static array $permissionAbilities = ['view_any', 'view', 'create', 'update'];

    protected static array $abilityMap = ['delete' => 'tenants.delete', 'restore' => 'tenants.delete'];

    protected static string|BackedEnum|null $navigationIcon = 'lucide-store';

    protected static string|UnitEnum|null $navigationGroup = 'Restaurants';

    protected static ?int $navigationSort = 10;

    protected static ?string $slug = 'tenants';

    protected static ?string $recordTitleAttribute = 'name';

    /** Global search: name plus subdomain (two restaurants can share a name). */
    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return $record instanceof Tenant ? $record->label() : (string) $record->getAttribute('name');
    }

    public static function getModelLabel(): string
    {
        return __('restaurant');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Restaurants');
    }

    /** @return Builder<Tenant> */
    public static function getEloquentQuery(): Builder
    {
        return Tenant::withTrashed()->with(['owner', 'liveSubscription.plan']);
    }

    /** @return list<string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'slug', 'owner.email', 'owner.phone'];
    }

    /** Show the Restaurants group first in global search (lower sorts earlier; default is 0). */
    public static function getGlobalSearchSort(): int
    {
        return -10;
    }

    public static function getGlobalSearchResultDetails(Model $record): array
    {
        /** @var Tenant $record */
        return [__('Owner') => (string) $record->owner?->email, __('Plan') => TenantActions::planLabel($record)];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label(__('Name'))->required()->maxLength(120)->live(onBlur: true)
                ->helperText(function (?string $state, ?Model $record): ?HtmlString {
                    if ($state === null || trim($state) === '') {
                        return null;
                    }
                    $other = Tenant::query()->whereRaw('lower(name) = ?', [mb_strtolower(trim($state))])
                        ->when($record, fn ($q) => $q->whereKeyNot($record->getKey()))->first();

                    return $other === null ? null : new HtmlString('<span class="text-warning-600">'.e(__('“:name” already uses this name (:host). This is only a warning.', ['name' => $other->name, 'host' => $other->slug.'.'.config('dinein.central_domain')])).'</span>');
                }),
            TextInput::make('cuisine')->label(__('Cuisine'))->maxLength(64),
            Toggle::make('show_on_landing')->label(__('Show on the landing page'))->helperText(__('Only with the owner\'s permission.')),
            TextInput::make('featured_sort')->label(__('Landing order'))->numeric()->minValue(0)->default(0),
            Toggle::make('is_demo')->label(__('Demo restaurant')),
            Toggle::make('is_test')->label(__('Test restaurant (hidden, deleted by checks)')),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->recordUrl(fn (Tenant $record): ?string => static::can('view', $record) ? static::getUrl('view', ['record' => $record]) : null)
            ->columns([
                TextColumn::make('name')->label(__('Restaurant'))->searchable(['name', 'slug'])->sortable()->wrap()
                    ->formatStateUsing(fn (Tenant $record): HtmlString => new HtmlString(
                        '<span class="font-semibold">'.e($record->name).'</span>'
                        .($record->is_demo ? '<span class="c-chip c-chip-neutral c-chip-square ms-1.5 !px-1.5 !py-0 text-[10px] uppercase">'.e(__('Demo')).'</span>' : '')
                        .($record->is_test ? '<span class="c-chip c-chip-active c-chip-square ms-1.5 !px-1.5 !py-0 text-[10px] uppercase">'.e(__('Test')).'</span>' : '')
                        .($record->trashed() ? '<span class="c-chip c-chip-neg c-chip-square ms-1.5 !px-1.5 !py-0 text-[10px] uppercase">'.e(__('Deleted')).'</span>' : '')
                        .'<br><span class="text-xs text-gray-500">'.e($record->slug.'.'.config('dinein.central_domain')).' · '.e((string) $record->owner?->email).'</span>')),
                TextColumn::make('owner.email')->label(__('Owner'))->searchable()->hidden(),
                TextColumn::make('owner.phone')->searchable()->hidden(),
                TextColumn::make('plan')->label(__('Plan'))
                    ->tooltip(fn (Tenant $record): ?string => $record->liveSubscription ? TenantActions::planLabel($record) : null)
                    ->state(fn (Tenant $record): HtmlString => new HtmlString($record->liveSubscription === null
                        ? '<span class="c-chip c-chip-neg c-chip-square">'.e(__('No subscription')).'</span>'
                        : '<span class="font-medium">'.e(PlatformOverview::shortPlan((string) $record->liveSubscription->plan?->name)).'</span>'
                            .' <span class="c-chip c-chip-square ms-1 '.match ($record->liveSubscription->status) {
                                SubscriptionStatus::Active => 'c-chip-pos', SubscriptionStatus::Trialing => 'c-chip-info', SubscriptionStatus::PastDue => 'c-chip-neg', default => 'c-chip-neutral',
                            }.'">'.e(__(str_replace('_', ' ', ucfirst($record->liveSubscription->status->value)))).'</span>'
                            .($record->liveSubscription->status === SubscriptionStatus::Trialing && $record->liveSubscription->trial_ends_at ? '<br><span class="text-xs text-[var(--text-muted)]">'.e(__('ends :d', ['d' => $record->liveSubscription->trial_ends_at->toFormattedDateString()])).'</span>' : ''))),
                TextColumn::make('status')->label(__('Status'))->badge()
                    ->formatStateUsing(fn (Tenant $record): string => $record->status->label())
                    ->color(fn (Tenant $record): string => match ($record->status) {
                        TenantStatus::Active => 'success', TenantStatus::Suspended, TenantStatus::Rejected, TenantStatus::Closed => 'danger', default => 'warning',
                    }),
                TextColumn::make('country_code')->label(__('Country'))->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('show_on_landing')->label(__('On landing'))->boolean()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')->label(__('Joined'))->date()->sortable(),
            ])
            ->filters([
                TernaryFilter::make('hide_test')->label(__('Test restaurants'))->placeholder(__('Hide'))->trueLabel(__('Show too'))->falseLabel(__('Only test'))
                    ->queries(true: fn (Builder $query) => $query, false: fn (Builder $query) => $query->where('is_test', true), blank: fn (Builder $query) => $query->where('is_test', false)),
                TernaryFilter::make('is_demo')->label(__('Demo')),
                SelectFilter::make('plan')->label(__('Plan'))->options(fn (): array => Plan::query()->orderBy('sort')->pluck('name', 'id')->all())
                    ->query(fn (Builder $query, array $data) => $data['value'] ? $query->whereHas('liveSubscription', fn (Builder $s) => $s->where('plan_id', $data['value'])) : $query),
                SelectFilter::make('billing')->label(__('Billing'))
                    ->options(['trialing' => __('Trialing'), 'active' => __('Active'), 'past_due' => __('Past due'), 'none' => __('No plan')])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        null, '' => $query,
                        'none' => $query->whereDoesntHave('liveSubscription'),
                        default => $query->whereHas('liveSubscription', fn (Builder $s) => $s->where('status', $data['value'])),
                    }),
                SelectFilter::make('gateway')->label(__('Gateway'))->options(['stripe' => 'Stripe', 'paypal' => 'PayPal', 'offline' => __('Manual / trial')])
                    ->query(fn (Builder $query, array $data) => $data['value'] ? $query->whereHas('liveSubscription', fn (Builder $s) => $s->where('gateway', $data['value'])) : $query),
                SelectFilter::make('country_code')->label(__('Country'))->options(fn (): array => Tenant::query()->whereNotNull('country_code')->distinct()->orderBy('country_code')->pluck('country_code', 'country_code')->all()),
                Filter::make('trial_ending')->label(__('Trial ends within 7 days'))
                    ->query(fn (Builder $query) => $query->whereHas('liveSubscription', fn (Builder $s) => $s->where('status', 'trialing')->whereBetween('trial_ends_at', [now(), now()->addDays(7)]))),
                Filter::make('suspended')->label(__('Suspended'))->query(fn (Builder $query) => $query->where('status', TenantStatus::Suspended)),
                Filter::make('created')->schema([DatePicker::make('from')->label(__('Joined from')), DatePicker::make('until')->label(__('Joined until'))])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $d) => $q->whereDate('created_at', '>=', $d))
                        ->when($data['until'] ?? null, fn (Builder $q, $d) => $q->whereDate('created_at', '<=', $d))),
                TrashedFilter::make(),
            ])
            ->recordActions([
                // The two most used actions as icon buttons (shown on row hover), everything else in the ⋯ menu.
                Action::make('open')->label(__('Open'))->tooltip(__('Open'))->iconButton()->icon('lucide-eye')->color('gray')
                    ->url(fn (Tenant $record): string => static::getUrl('view', ['record' => $record]))->visible(fn (Tenant $record): bool => static::can('view', $record)),
                Action::make('visitQuick')->label(__('Visit website'))->tooltip(__('Visit website'))->iconButton()->icon('lucide-external-link')->color('gray')
                    ->url(fn (Tenant $record): string => $record->url(), shouldOpenInNewTab: true),
                ActionGroup::make([EditAction::make(), ...TenantActions::all()]),
            ])
            ->emptyStateHeading(__('No restaurants match'))
            ->emptyStateDescription(__('Clear the filters, or create a restaurant for a customer by hand.'));
    }

    public static function getPages(): array
    {
        return [
            'index' => TenantResource\ListTenants::route('/'),
            'create' => TenantResource\CreateTenantPage::route('/create'),
            'view' => TenantResource\ViewTenant::route('/{record}'),
        ];
    }
}
