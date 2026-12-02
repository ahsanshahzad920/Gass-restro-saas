<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources;

use App\Billing\BillingException;
use App\Billing\SubscriptionService;
use App\Enums\PaymentGateway as GatewayKey;
use App\Enums\SubscriptionStatus;
use App\Filament\Platform\PlatformResource;
use App\Models\Activity;
use App\Models\PlanPrice;
use App\Models\PlatformGateway;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Money\Money;
use BackedEnum;
use Carbon\CarbonInterface;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\GlobalSearch\GlobalSearchResult;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use UnitEnum;

/** Every restaurant subscription, with cancel, resume, change plan, extend trial and offline renewal. */
class SubscriptionResource extends PlatformResource
{
    protected static ?string $model = Subscription::class;

    protected static string $permissionModule = 'subscriptions';

    protected static array $permissionAbilities = ['view_any'];

    protected static string|BackedEnum|null $navigationIcon = 'lucide-repeat';

    protected static string|UnitEnum|null $navigationGroup = 'Billing';

    protected static ?int $navigationSort = 20;

    protected static ?string $recordTitleAttribute = 'ulid';

    /**
     * Subscriptions are tenant-owned, so the search runs unscoped on restaurant name/subdomain and gateway ids.
     *
     * @return Collection<int, GlobalSearchResult>
     */
    public static function getGlobalSearchResults(string $search): Collection
    {
        $tenants = Tenant::query()->where(fn (Builder $q) => $q->where('name', 'like', '%'.$search.'%')->orWhere('slug', 'like', '%'.$search.'%'))->limit(20)->pluck('id');

        return static::getEloquentQuery()->where(fn (Builder $q) => $q->whereIn('tenant_id', $tenants)->orWhere('gateway_subscription_id', 'like', '%'.$search.'%')->orWhere('ulid', $search))
            ->limit(10)->get()
            ->map(fn (Subscription $s): GlobalSearchResult => new GlobalSearchResult(static::getGlobalSearchResultTitle($s), static::getGlobalSearchResultUrl($s), static::getGlobalSearchResultDetails($s)));
    }

    /** @return list<string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['ulid', 'gateway_subscription_id', 'tenant.name', 'tenant.slug'];
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        /** @var Subscription $record */
        return ($record->tenant?->label() ?? '?').' · '.($record->plan->name ?? '');
    }

    public static function getGlobalSearchResultDetails(Model $record): array
    {
        /** @var Subscription $record */
        return [__('Restaurant') => (string) $record->tenant?->name, __('Status') => $record->status->value];
    }

    public static function getGlobalSearchResultUrl(Model $record): string
    {
        /** @var Subscription $record */
        return url('admin/subscriptions').'?'.http_build_query(['tableSearch' => $record->tenant?->name]);
    }

    public static function getModelLabel(): string
    {
        return __('subscription');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Subscriptions');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    /** @return Builder<Subscription> */
    public static function getEloquentQuery(): Builder
    {
        return Subscription::withoutTenancy()->with(['tenant', 'plan', 'planPrice', 'pendingPrice.plan', 'coupon']);
    }

    /** Runs a service call and reports the result. */
    private static function run(callable $call, string $done): void
    {
        try {
            $call(app(SubscriptionService::class));
            Notification::make()->title($done)->success()->send();
        } catch (BillingException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('tenant.name')->label(__('Restaurant'))->searchable()->description(fn (Subscription $record): ?string => $record->tenant?->slug),
                TextColumn::make('plan.name')->label(__('Plan'))->wrap()
                    ->description(fn (Subscription $record): ?string => $record->pendingPrice ? __('→ :plan at renewal', ['plan' => $record->pendingPrice->plan->name]) : null),
                TextColumn::make('amount_minor')->label(__('Price'))->alignEnd()->toggleable(isToggledHiddenByDefault: true)
                    ->formatStateUsing(fn (Subscription $record): string => (new Money($record->amount_minor, $record->currency_code))->format().' / '.$record->interval->value),
                TextColumn::make('status')->label(__('Status'))->badge()
                    ->formatStateUsing(fn (Subscription $record): string => __(str_replace('_', ' ', ucfirst($record->status->value))).($record->cancel_at_period_end ? ' · '.__('ends') : ''))
                    ->color(fn (Subscription $record): string => match ($record->status) {
                        SubscriptionStatus::Active => $record->cancel_at_period_end ? 'warning' : 'success',
                        SubscriptionStatus::Trialing => 'info',
                        SubscriptionStatus::PastDue => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('gateway')->label(__('Gateway'))->formatStateUsing(fn (Subscription $record): string => $record->gateway->name)->toggleable(),
                TextColumn::make('current_period_ends_at')->label(__('Renews / ends'))->date()->sortable(),
                TextColumn::make('coupon.code')->label(__('Coupon'))->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')->label(__('Started'))->date()->sortable()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('Status'))->multiple()
                    ->options(collect(SubscriptionStatus::cases())->mapWithKeys(fn (SubscriptionStatus $s): array => [$s->value => __(str_replace('_', ' ', ucfirst($s->value)))])->all())
                    ->default(['trialing', 'active', 'past_due']),
                SelectFilter::make('gateway')->label(__('Gateway'))->options(['stripe' => 'Stripe', 'paypal' => 'PayPal', 'offline' => __('Offline / trial')]),
                SelectFilter::make('plan_id')->label(__('Plan'))->relationship('plan', 'name'),
                SelectFilter::make('currency_code')->label(__('Currency'))->options(['USD' => 'USD', 'AUD' => 'AUD']),
            ])
            ->recordActions([
                ActionGroup::make([
                    Action::make('timeline')->label(__('Timeline'))->icon('lucide-history')->slideOver()
                        ->modalSubmitAction(false)->modalCancelActionLabel(__('Close'))
                        ->modalContent(fn (Subscription $record): HtmlString => self::timeline($record)),
                    Action::make('sync')->label(__('Sync from gateway'))->icon('lucide-refresh-cw')
                        ->authorize(fn (): bool => self::allowed('subscriptions.sync'))
                        ->visible(fn (Subscription $record): bool => $record->gateway_subscription_id !== null && ! str_starts_with((string) $record->gateway_subscription_id, 'demo_'))
                        ->action(fn (Subscription $record) => self::run(fn (SubscriptionService $s) => $s->refreshFromGateway($record, auth()->user()), __('Synced from the gateway.'))),
                    Action::make('openGateway')->label(fn (Subscription $record): string => __('Open in :g', ['g' => $record->gateway->name]))->icon('lucide-external-link')
                        ->visible(fn (Subscription $record): bool => $record->gateway_subscription_id !== null && in_array($record->gateway, [GatewayKey::Stripe, GatewayKey::PayPal], true) && ! str_starts_with((string) $record->gateway_subscription_id, 'demo_'))
                        ->url(fn (Subscription $record): string => self::gatewayUrl($record), shouldOpenInNewTab: true),
                    Action::make('cancel')->label(__('Cancel'))->icon('lucide-x')->color('danger')
                        ->authorize(fn (): bool => self::allowed('subscriptions.cancel'))->visible(fn (Subscription $record): bool => $record->isLive() && ! $record->cancel_at_period_end)
                        ->schema([
                            Toggle::make('at_end')->label(__('At the end of the paid period'))->default(true),
                            TextInput::make('reason')->label(__('Reason'))->maxLength(255),
                        ])
                        ->action(fn (Subscription $record, array $data) => self::run(fn (SubscriptionService $s) => $s->cancel($record, (bool) $data['at_end'], $data['reason'] ?? null, auth()->user()), __('Subscription cancelled.'))),
                    Action::make('resume')->label(__('Resume'))->icon('lucide-rotate-ccw')
                        ->authorize(fn (): bool => self::allowed('subscriptions.resume'))->visible(fn (Subscription $record): bool => $record->isLive() && $record->cancel_at_period_end)
                        ->requiresConfirmation()
                        ->action(fn (Subscription $record) => self::run(fn (SubscriptionService $s) => $s->resume($record, auth()->user()), __('Subscription resumed.'))),
                    Action::make('swap')->label(__('Change plan'))->icon('lucide-arrow-left-right')
                        ->authorize(fn (): bool => self::allowed('subscriptions.swap'))->visible(fn (Subscription $record): bool => $record->isLive())
                        ->schema([
                            Select::make('price')->label(__('New price'))->required()
                                ->options(fn (Subscription $record): array => PlanPrice::query()->with('plan')->where('is_active', true)->where('currency_code', $record->currency_code)->whereKeyNot($record->plan_price_id)->get()
                                    ->mapWithKeys(fn (PlanPrice $p): array => [$p->id => $p->plan->name.' · '.$p->amount()->format().' / '.$p->interval->value])->all()),
                        ])
                        ->modalDescription(__('Upgrades apply now with proration. Downgrades apply at renewal. PayPal asks the payer to approve a new price, so for PayPal the owner must change it from their Billing page.'))
                        ->action(fn (Subscription $record, array $data) => self::run(function (SubscriptionService $s) use ($record, $data): void {
                            if ($record->gateway === GatewayKey::PayPal && $record->gateway_subscription_id !== null) {
                                throw new BillingException(__('PayPal subscribers change plan from their own Billing page.'));
                            }
                            $s->swap($record, PlanPrice::query()->with('plan')->findOrFail($data['price']), url('/'), auth()->user());
                        }, __('Plan changed.'))),
                    Action::make('extend')->label(__('Extend trial'))->icon('lucide-calendar-plus')
                        ->authorize(fn (): bool => self::allowed('tenants.extend_trial'))->visible(fn (Subscription $record): bool => $record->status === SubscriptionStatus::Trialing)
                        ->schema([TextInput::make('days')->label(__('Extra days'))->numeric()->required()->minValue(1)->maxValue(90)->default(7)])
                        ->action(fn (Subscription $record, array $data) => self::run(fn (SubscriptionService $s) => $s->extendTrial($record, (int) $data['days'], auth()->user()), __('Trial extended.'))),
                    Action::make('offline')->label(__('Record bank transfer'))->icon('lucide-landmark')
                        ->authorize(fn (): bool => self::allowed('subscriptions.record_offline'))->visible(fn (Subscription $record): bool => $record->gateway === GatewayKey::Offline && in_array($record->status, [SubscriptionStatus::Trialing, SubscriptionStatus::Active, SubscriptionStatus::PastDue, SubscriptionStatus::Expired], true))
                        ->schema([TextInput::make('reference')->label(__('Bank reference'))->required()->maxLength(80)])
                        ->modalDescription(fn (Subscription $record): string => __('Records :amount as paid and extends the plan by one :interval.', ['amount' => (new Money($record->amount_minor, $record->currency_code))->format(), 'interval' => $record->interval->value]))
                        ->action(fn (Subscription $record, array $data) => self::run(fn (SubscriptionService $s) => $s->markPaidOffline($record, $data['reference'], auth()->user()), __('Payment recorded and invoice issued.'))),
                ]),
            ]);
    }

    /** Stripe/PayPal dashboard page of the subscription (test or live mode from the gateway settings). */
    public static function gatewayUrl(Subscription $s): string
    {
        $test = (bool) PlatformGateway::query()->where('gateway', $s->gateway)->value('is_test_mode');

        return $s->gateway === GatewayKey::Stripe
            ? 'https://dashboard.stripe.com/'.($test ? 'test/' : '').'subscriptions/'.$s->gateway_subscription_id
            : 'https://www.'.($test ? 'sandbox.' : '').'paypal.com/billing/subscriptions/'.$s->gateway_subscription_id;
    }

    /** Status changes and payments of one subscription, newest first. */
    private static function timeline(Subscription $s): HtmlString
    {
        /** @var Collection<int, array{at: CarbonInterface|null, text: string}> $events */
        $events = collect([['at' => $s->created_at, 'text' => (string) __('Created · :plan · :status', ['plan' => $s->plan?->name, 'status' => $s->status->value])]]);
        foreach (Activity::query()->with('causer')->where('subject_type', $s->getMorphClass())->where('subject_id', $s->id)->get() as $a) {
            $who = $a->causer instanceof User ? ' · '.$a->causer->name : '';
            $events->push(['at' => $a->created_at, 'text' => (string) $a->description.$who]);
        }
        foreach (SubscriptionPayment::withoutTenancy()->where('subscription_id', $s->id)->get() as $p) {
            $events->push(['at' => $p->paid_at ?? $p->created_at, 'text' => __('Payment :status · :amount', ['status' => $p->status->value, 'amount' => (new Money($p->amount_minor, $p->currency_code))->format()])]);
        }
        foreach (['trial_ends_at' => __('Trial ends'), 'canceled_at' => __('Cancelled'), 'ended_at' => __('Ended')] as $field => $label) {
            if ($s->{$field} !== null) {
                $events->push(['at' => $s->{$field}, 'text' => $label]);
            }
        }
        $html = '<ol class="relative ms-3 border-s ps-6 text-sm">';
        foreach ($events->sortByDesc('at') as $e) {
            $html .= '<li class="mb-4"><span class="absolute -start-1.5 mt-1.5 size-3 rounded-full bg-primary-500"></span><p class="text-gray-500">'.e((string) $e['at']?->toDayDateTimeString()).'</p><p class="font-medium">'.e((string) $e['text']).'</p></li>';
        }

        return new HtmlString($html.'</ol>');
    }

    public static function getPages(): array
    {
        return ['index' => SubscriptionResource\ManageSubscriptions::route('/')];
    }
}
