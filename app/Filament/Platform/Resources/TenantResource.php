<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources;

use App\Actions\Impersonation\StartImpersonation;
use App\Actions\Tenants\ChangeTenantStatus;
use App\Billing\SubscriptionService;
use App\Enums\SubscriptionStatus;
use App\Enums\TenantStatus;
use App\Filament\Platform\PlatformResource;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Models\Tenant;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Hash;
use UnitEnum;

/** Every restaurant: plan, subscription state, status changes, trial extensions, comped plans and impersonation. */
class TenantResource extends PlatformResource
{
    protected static ?string $model = Tenant::class;

    protected static string $permissionModule = 'tenants';

    protected static array $permissionAbilities = ['view_any', 'update'];

    protected static string|BackedEnum|null $navigationIcon = 'lucide-store';

    protected static string|UnitEnum|null $navigationGroup = 'Restaurants';

    protected static ?int $navigationSort = 10;

    protected static ?string $slug = 'tenants';

    public static function getModelLabel(): string
    {
        return __('restaurant');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Restaurants');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label(__('Name'))->required()->maxLength(120),
            TextInput::make('cuisine')->label(__('Cuisine'))->maxLength(64),
            Toggle::make('show_on_landing')->label(__('Show on the landing page'))->helperText(__('Only with the owner\'s permission. Demo restaurants are never shown on a live site.')),
            Toggle::make('is_demo')->label(__('Demo restaurant')),
            TextInput::make('featured_sort')->label(__('Landing order'))->numeric()->minValue(0)->default(0),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['owner', 'liveSubscription.plan']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')->label(__('Restaurant'))->searchable()->sortable()
                    ->description(fn (Tenant $record): string => $record->slug.'.'.config('dinein.central_domain'))
                    ->url(fn (Tenant $record): string => $record->url(), shouldOpenInNewTab: true),
                TextColumn::make('owner.email')->label(__('Owner'))->searchable()->toggleable(),
                TextColumn::make('status')->label(__('Status'))->badge()
                    ->formatStateUsing(fn (Tenant $record): string => $record->status->label())
                    ->color(fn (Tenant $record): string => match ($record->status) {
                        TenantStatus::Active => 'success',
                        TenantStatus::Suspended, TenantStatus::Rejected, TenantStatus::Closed => 'danger',
                        default => 'warning',
                    }),
                TextColumn::make('liveSubscription.plan.name')->label(__('Plan'))->placeholder(__('No plan')),
                TextColumn::make('liveSubscription.status')->label(__('Billing'))->badge()->placeholder('—')
                    ->formatStateUsing(fn ($state): string => __(str_replace('_', ' ', ucfirst($state instanceof SubscriptionStatus ? $state->value : (string) $state))))
                    ->color(fn ($state): string => match ($state) {
                        SubscriptionStatus::Active => 'success',
                        SubscriptionStatus::Trialing => 'info',
                        SubscriptionStatus::PastDue => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('liveSubscription.trial_ends_at')->label(__('Trial ends'))->date()->placeholder('—')->toggleable(),
                TextColumn::make('country_code')->label(__('Country'))->toggleable(),
                IconColumn::make('show_on_landing')->label(__('On landing'))->boolean()->toggleable(),
                TextColumn::make('created_at')->label(__('Joined'))->date()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('Status'))->options(collect(TenantStatus::cases())->mapWithKeys(fn (TenantStatus $s): array => [$s->value => $s->label()])->all()),
                SelectFilter::make('plan')->label(__('Plan'))->options(fn (): array => Plan::query()->pluck('name', 'id')->all())
                    ->query(fn (Builder $query, array $data) => $data['value'] ? $query->whereHas('liveSubscription', fn (Builder $s) => $s->where('plan_id', $data['value'])) : $query),
                SelectFilter::make('billing')->label(__('Billing'))
                    ->options(['trialing' => __('Trialing'), 'active' => __('Active'), 'past_due' => __('Past due'), 'none' => __('No plan')])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        null, '' => $query,
                        'none' => $query->whereDoesntHave('liveSubscription'),
                        default => $query->whereHas('liveSubscription', fn (Builder $s) => $s->where('status', $data['value'])),
                    }),
                TernaryFilter::make('show_on_landing')->label(__('On landing')),
                TernaryFilter::make('is_demo')->label(__('Demo')),
            ])
            ->recordActions([
                ActionGroup::make([
                    EditAction::make(),
                    Action::make('impersonate')->label(__('Sign in as owner'))->icon('lucide-log-in')
                        ->authorize(fn (): bool => self::allowed('tenants.impersonate'))
                        ->schema([
                            TextInput::make('reason')->label(__('Reason (logged)'))->required()->minLength(5)->maxLength(255),
                            TextInput::make('password')->label(__('Your password'))->password()->required()
                                ->rule(fn () => fn (string $attribute, mixed $value, \Closure $fail) => Hash::check((string) $value, (string) auth()->user()?->password) ? null : $fail(__('The password is incorrect.'))),
                        ])
                        ->action(function (Tenant $record, array $data): void {
                            app(StartImpersonation::class)->handle(request(), auth()->user(), $record, $data['reason']);
                            redirect()->route('panel.home', $record->slug);
                        }),
                    Action::make('suspend')->label(__('Suspend'))->icon('lucide-pause')->color('danger')
                        ->authorize(fn (): bool => self::allowed('tenants.suspend'))->visible(fn (Tenant $record): bool => $record->status === TenantStatus::Active)
                        ->schema([TextInput::make('reason')->label(__('Reason shown to the owner'))->required()->maxLength(255)])
                        ->action(fn (Tenant $record, array $data) => app(ChangeTenantStatus::class)->handle($record, TenantStatus::Suspended, auth()->user(), $data['reason'])),
                    Action::make('activate')->label(__('Activate'))->icon('lucide-play')->color('success')
                        ->authorize(fn (): bool => self::allowed('tenants.suspend'))->visible(fn (Tenant $record): bool => in_array($record->status, [TenantStatus::Suspended, TenantStatus::PendingReview, TenantStatus::Rejected], true))
                        ->requiresConfirmation()
                        ->action(fn (Tenant $record) => app(ChangeTenantStatus::class)->handle($record, TenantStatus::Active, auth()->user())),
                    Action::make('extendTrial')->label(__('Extend trial'))->icon('lucide-calendar-plus')
                        ->authorize(fn (): bool => self::allowed('tenants.extend_trial'))->visible(fn (Tenant $record): bool => $record->liveSubscription?->status === SubscriptionStatus::Trialing)
                        ->schema([TextInput::make('days')->label(__('Extra days'))->numeric()->required()->minValue(1)->maxValue(90)->default(7)])
                        ->action(function (Tenant $record, array $data): void {
                            app(SubscriptionService::class)->extendTrial($record->liveSubscription, (int) $data['days'], auth()->user());
                            Notification::make()->title(__('Trial extended.'))->success()->send();
                        }),
                    Action::make('givePlan')->label(__('Start a trial or comped plan'))->icon('lucide-gift')
                        ->authorize(fn (): bool => self::allowed('tenants.give_comp_plan'))->visible(fn (Tenant $record): bool => $record->liveSubscription === null)
                        ->schema([
                            Select::make('price')->label(__('Plan'))->required()
                                ->options(fn (): array => PlanPrice::query()->with('plan')->where('is_active', true)->get()
                                    ->mapWithKeys(fn (PlanPrice $p): array => [$p->id => $p->plan->name.' · '.$p->amount()->format().' / '.$p->interval->value])->all()),
                            TextInput::make('days')->label(__('Days'))->numeric()->required()->minValue(1)->maxValue(365)->default(14),
                        ])
                        ->action(function (Tenant $record, array $data): void {
                            app(SubscriptionService::class)->startTrial($record, PlanPrice::query()->with('plan')->findOrFail($data['price']), (int) $data['days']);
                            Notification::make()->title(__('Plan started.'))->success()->send();
                        }),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => TenantResource\ManageTenants::route('/')];
    }
}
