<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Pages;

use App\Billing\BillingException;
use App\Billing\Gateways;
use App\Billing\SubscriptionService;
use App\Enums\BillingInterval;
use App\Enums\PaymentGateway as GatewayKey;
use App\Enums\UsageMetric;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\PlanFeature;
use App\Models\PlanPrice;
use App\Models\PlatformCoupon;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Support\Money\Money;
use App\Support\Tenancy\Impersonation;
use App\Support\Tenancy\TenantPlan;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\URL;
use UnitEnum;

/**
 * The owner's subscription: plan and status, usage against the plan, change plan or interval,
 * pay (Stripe or PayPal), cancel or resume, card details, billing details and invoices.
 */
class Billing extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = 'lucide-credit-card';

    protected static string|UnitEnum|null $navigationGroup = 'Team & Settings';

    protected static ?int $navigationSort = 50;

    protected static ?string $slug = 'billing';

    protected string $view = 'filament.restaurant.billing';

    public string $interval = 'monthly';

    public string $currency = 'USD';

    /** @var array<string, string|null> */
    public array $details = [];

    public static function getNavigationLabel(): string
    {
        return __('Plan & billing');
    }

    public function getTitle(): string
    {
        return __('Plan & billing');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('billing.manage') ?? false;
    }

    public function mount(): void
    {
        $tenant = $this->tenant();
        $current = $this->subscription();
        $currencies = $this->currencies();
        $this->currency = $current->currency_code ?? (in_array($tenant->currency_code, $currencies, true) ? $tenant->currency_code : ($currencies[0] ?? 'USD'));
        $this->interval = $current?->interval === BillingInterval::Yearly ? 'yearly' : 'monthly';
        $extra = $tenant->getAttributes();
        $this->details = [
            'billing_name' => $extra['billing_name'] ?? null,
            'billing_email' => $extra['billing_email'] ?? null,
            'billing_address' => $extra['billing_address'] ?? null,
            'tax_id' => $extra['tax_id'] ?? null,
        ];

        if (($flash = session('billing')) !== null) {
            Notification::make()->title(match ($flash) {
                'paid' => __('Thank you. Your plan is active.'),
                'canceled' => __('Checkout cancelled. Nothing was charged.'),
                default => __('Payment received. It can take a minute to show here.'),
            })->{$flash === 'canceled' ? 'warning' : 'success'}()->send();
        }
    }

    public function tenant(): Tenant
    {
        /** @var Tenant */
        return tenant();
    }

    public function subscription(): ?Subscription
    {
        return app(SubscriptionService::class)->current($this->tenant());
    }

    /** @return list<string> */
    public function currencies(): array
    {
        return PlanPrice::query()->where('is_active', true)->distinct()->orderBy('currency_code')->pluck('currency_code')->all();
    }

    /** @return Collection<int, Plan> */
    public function plans(): Collection
    {
        return Plan::query()->where('is_active', true)->orderBy('sort')
            ->with(['prices' => fn ($q) => $q->where('is_active', true)])
            ->get();
    }

    public function priceFor(Plan $plan): ?PlanPrice
    {
        return $plan->prices->first(fn (PlanPrice $p): bool => $p->interval->value === $this->interval && $p->currency_code === $this->currency);
    }

    /** @return list<array{label: string, used: int, limit: int|null, percent: int}> */
    public function usage(): array
    {
        $plan = app(TenantPlan::class);
        $rows = [];
        foreach (UsageMetric::cases() as $metric) {
            $limit = $plan->limit($this->tenant(), $metric);
            $used = $plan->usage($this->tenant(), $metric);
            $rows[] = ['label' => ucfirst($metric->label()), 'used' => $used, 'limit' => $limit, 'percent' => $limit ? (int) min(100, round($used / $limit * 100)) : 0];
        }

        return $rows;
    }

    /** @return Collection<int, PlanFeature> */
    public function features(): Collection
    {
        return PlanFeature::query()->where('is_public', true)->where('type', 'flag')->orderBy('sort')->get();
    }

    /** @return list<GatewayKey> */
    public function gateways(): array
    {
        return app(Gateways::class)->available();
    }

    public function money(int $minor, string $currency): string
    {
        return (new Money($minor, $currency))->format();
    }

    public function choosePlanAction(): Action
    {
        return Action::make('choosePlan')
            ->label(__('Choose'))
            ->disabled(fn (): bool => app(Impersonation::class)->active())->tooltip(fn (): ?string => app(Impersonation::class)->active() ? __('Only the owner can change payment details or the plan.') : null)
            ->modalHeading(fn (array $arguments): string => __('Switch to :plan', ['plan' => PlanPrice::query()->with('plan')->find($arguments['price'] ?? 0)?->plan->name ?? '']))
            ->modalDescription(function (array $arguments): string {
                $price = PlanPrice::query()->find($arguments['price'] ?? 0);
                $current = $this->subscription();
                if ($price === null) {
                    return '';
                }
                if ($current?->isLive() && $current->gateway_subscription_id !== null) {
                    return SubscriptionService::monthly($price) >= SubscriptionService::monthly($current->planPrice)
                        ? __('The change applies now. You pay the difference for the rest of this period.')
                        : __('The change applies at the end of the period you have paid for, on :date.', ['date' => $current->current_period_ends_at?->toFormattedDateString()]);
                }

                return __(':amount per :interval.', ['amount' => $price->amount()->format(), 'interval' => $price->interval === BillingInterval::Yearly ? __('year') : __('month')]);
            })
            ->schema(fn (): array => $this->needsCheckout() ? [
                Radio::make('gateway')->label(__('Pay with'))->required()
                    ->options(collect($this->gateways())->mapWithKeys(fn (GatewayKey $g): array => [$g->value => $g === GatewayKey::Stripe ? __('Card (Stripe)') : 'PayPal'])->all())
                    ->default($this->gateways()[0]->value ?? null),
                TextInput::make('coupon')->label(__('Coupon code'))->maxLength(32)->helperText(__('PayPal applies only coupons that discount every payment.')),
            ] : [])
            ->action(function (array $data, array $arguments): void {
                $price = PlanPrice::query()->with('plan')->where('is_active', true)->findOrFail($arguments['price'] ?? 0);
                $service = app(SubscriptionService::class);
                $current = $this->subscription();

                try {
                    if (! $this->needsCheckout()) {
                        $url = $service->swap($current, $price, static::getUrl(), auth()->user());
                        if ($url !== null) {
                            $this->redirect($url);

                            return;
                        }
                        Notification::make()->title(__('Plan updated.'))->success()->send();

                        return;
                    }

                    if ($this->gateways() === []) {
                        throw new BillingException(__('Online payment is not available yet. Contact us to pay by bank transfer.'));
                    }
                    $coupon = PlatformCoupon::findUsable($data['coupon'] ?? null, $price);
                    if (($data['coupon'] ?? '') !== '' && $coupon === null) {
                        throw new BillingException(__('That coupon is not valid for this plan.'));
                    }

                    $this->redirect($service->checkout($this->tenant(), $price, GatewayKey::from((string) $data['gateway']), $coupon));
                } catch (BillingException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                }
            });
    }

    /** True when choosing a plan means paying at a provider (no live paid subscription to change). */
    public function needsCheckout(): bool
    {
        $current = $this->subscription();

        return $current === null || ! $current->isLive() || $current->gateway_subscription_id === null;
    }

    public function cancelAction(): Action
    {
        return Action::make('cancel')->label(__('Cancel plan'))->color('danger')->link()
            ->disabled(fn (): bool => app(Impersonation::class)->active())->tooltip(fn (): ?string => app(Impersonation::class)->active() ? __('Only the owner can change payment details or the plan.') : null)
            ->visible(fn (): bool => $this->subscription()?->isLive() === true && ! $this->subscription()->cancel_at_period_end)
            ->requiresConfirmation()
            ->modalDescription(fn (): string => $this->subscription()?->onTrial()
                ? __('Your trial ends now and the restaurant is paused. Nothing is deleted.')
                : __('You keep every feature until :date. You can resume before then.', ['date' => $this->subscription()?->current_period_ends_at?->toFormattedDateString() ?? '-']))
            ->schema([Textarea::make('reason')->label(__('Why are you leaving? (optional)'))->maxLength(500)])
            ->action(function (array $data): void {
                $s = $this->subscription();
                try {
                    app(SubscriptionService::class)->cancel($s, ! $s->onTrial(), $data['reason'] ?? null, auth()->user());
                    Notification::make()->title(__('Your plan is cancelled.'))->success()->send();
                } catch (BillingException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                }
            });
    }

    public function resumeAction(): Action
    {
        return Action::make('resume')->label(__('Resume plan'))->icon('lucide-rotate-ccw')
            ->visible(fn (): bool => $this->subscription()?->cancel_at_period_end === true && $this->subscription()->isLive())
            ->action(function (): void {
                try {
                    app(SubscriptionService::class)->resume($this->subscription(), auth()->user());
                    Notification::make()->title(__('Your plan continues.'))->success()->send();
                } catch (BillingException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                }
            });
    }

    public function paymentMethodAction(): Action
    {
        return Action::make('paymentMethod')->label(__('Update payment details'))->icon('lucide-wallet')->color('gray')
            ->disabled(fn (): bool => app(Impersonation::class)->active())->tooltip(fn (): ?string => app(Impersonation::class)->active() ? __('Only the owner can change payment details or the plan.') : null)
            ->visible(fn (): bool => $this->subscription()?->gateway_subscription_id !== null)
            ->action(function (): void {
                $s = $this->subscription();
                $url = rescue(fn () => app(Gateways::class)->get($s->gateway)->manageUrl($s, static::getUrl()), report: false);
                $url !== null ? $this->redirect($url) : Notification::make()->title(__('Change your card from the receipt email, or contact us.'))->warning()->send();
            });
    }

    public function saveDetails(): void
    {
        $data = $this->validate([
            'details.billing_name' => ['nullable', 'string', 'max:120'],
            'details.billing_email' => ['nullable', 'email', 'max:190'],
            'details.billing_address' => ['nullable', 'string', 'max:500'],
            'details.tax_id' => ['nullable', 'string', 'max:40'],
        ])['details'];

        $tenant = $this->tenant();
        foreach ($data as $key => $value) {
            $tenant->setAttribute($key, $value === '' ? null : $value);
        }
        $tenant->save();

        Notification::make()->title(__('Billing details saved. They appear on new invoices.'))->success()->send();
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading(__('Invoices'))
            ->query(Invoice::query()->with('payments')->latest('issued_at'))
            ->columns([
                TextColumn::make('number')->label(__('Invoice')),
                TextColumn::make('issued_at')->label(__('Date'))->date(),
                TextColumn::make('total_minor')->label(__('Total'))->formatStateUsing(fn (Invoice $record): string => $this->money($record->total_minor, $record->currency_code)),
                TextColumn::make('status')->label(__('Status'))->badge()
                    ->formatStateUsing(fn (Invoice $record): string => ($refunded = (int) $record->payments->sum('refunded_minor')) > 0
                        ? __('Refunded :amount', ['amount' => $this->money($refunded, $record->currency_code)])
                        : __(ucfirst($record->status->value))),
            ])
            ->recordActions([
                Action::make('pdf')->label(__('PDF'))->icon('lucide-download')
                    ->url(fn (Invoice $record): string => URL::signedRoute('billing.invoice', $record->ulid), shouldOpenInNewTab: true),
            ])
            ->emptyStateHeading(__('No invoices yet'));
    }
}
