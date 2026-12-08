<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources\TenantResource;

use App\Actions\Impersonation\StartImpersonation;
use App\Actions\Security\ResetTwoFactor;
use App\Actions\Tenants\ChangeTenantStatus;
use App\Billing\BillingException;
use App\Billing\SubscriptionService;
use App\Enums\MembershipStatus;
use App\Enums\PaymentGateway as GatewayKey;
use App\Enums\SubscriptionStatus;
use App\Enums\TenantStatus;
use App\Filament\Support\Autofill;
use App\Filament\Support\PaymentSettingsForm;
use App\Jobs\ExportRestaurantData;
use App\Models\DataExport;
use App\Models\Membership;
use App\Models\PlanPrice;
use App\Models\PlatformCoupon;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Money\Money;
use App\Support\Platform\OwnerInvite;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Every restaurant action of the Platform panel, used on the list (row menu) and the restaurant page
 * (header). Each one has its own permission (authorize() = hidden and refused), a confirmation saying
 * what happens, and an audit entry.
 */
final class TenantActions
{
    private static function can(string $permission): bool
    {
        return auth()->user()?->canPlatform($permission) ?? false;
    }

    /** @param array<string, mixed> $props */
    private static function log(Tenant $t, string $event, string $text, array $props = []): void
    {
        activity('platform')->causedBy(auth()->user())->performedOn($t)->event('tenant.'.$event)->withProperties($props)->log($text.' — '.$t->name);
    }

    /** Runs the call and turns known errors into a red notification. */
    private static function run(callable $call, string $done): void
    {
        try {
            $call();
            Notification::make()->title($done)->success()->send();
        } catch (BillingException|ValidationException|\InvalidArgumentException $e) {
            Notification::make()->title($e instanceof ValidationException ? collect($e->errors())->flatten()->first() : $e->getMessage())->danger()->send();
        }
    }

    private static function live(Tenant $t): ?Subscription
    {
        $s = app(SubscriptionService::class)->current($t);

        return $s?->isLive() ? $s : null;
    }

    /** @return array<int, string> */
    private static function priceOptions(?string $currency = null): array
    {
        return PlanPrice::query()->with('plan')->where('is_active', true)->when($currency, fn ($q) => $q->where('currency_code', $currency))->get()
            ->mapWithKeys(fn (PlanPrice $p): array => [$p->id => $p->plan->name.' · '.$p->amount()->format().' / '.$p->interval->value])->all();
    }

    /** @return list<Action> */
    public static function all(): array
    {
        return [
            Action::make('visit')->label(__('Visit website'))->icon('lucide-external-link')->color('gray')
                ->url(fn (Tenant $record): string => $record->url(), shouldOpenInNewTab: true),

            Action::make('impersonate')->label(__('Sign in as owner'))->icon('lucide-log-in')
                ->authorize(fn (): bool => self::can('tenants.impersonate'))
                ->visible(fn (Tenant $record): bool => ! $record->trashed())
                ->modalDescription(__('You will see the back office as the owner sees it. Everything you do is logged under your name.'))
                ->schema([
                    // Not a login form: a textarea is never autofilled with a saved username (browsers ignore autocomplete=off on a text input next to a password).
                    Textarea::make('reason')->rows(2)->label(__('Reason (logged)'))->required()->minLength(5)->maxLength(255)
                        ->autocomplete('off')->extraInputAttributes(['name' => 'impersonation_reason', 'id' => 'impersonation-reason', ...Autofill::IGNORE], merge: true),
                    TextInput::make('password')->label(__('Your password'))->password()->required()->default(null)
                        ->autocomplete('current-password')->extraInputAttributes(['name' => 'impersonation_password_confirm', ...Autofill::IGNORE], merge: true)
                        ->rule(fn () => fn (string $attribute, mixed $value, \Closure $fail) => Hash::check((string) $value, (string) auth()->user()?->password) ? null : $fail(__('The password is incorrect.'))),
                ])
                ->action(function (Tenant $record, array $data): void {
                    app(StartImpersonation::class)->handle(request(), auth()->user(), $record, $data['reason']);
                    // Straight into the restaurant's back office (Hub), with the "Viewing as" banner on every page.
                    redirect()->to(url('manage/'.$record->slug.'/hub'));
                }),

            // The restaurant's own Stripe / PayPal keys, set up on its behalf. Super-admin only; runs inside the restaurant.
            Action::make('payments')->label(__('Online payments'))->icon('lucide-credit-card')->color('gray')
                ->authorize(fn (): bool => auth()->user()?->isSuperAdmin() ?? false)
                ->visible(fn (Tenant $record): bool => ! $record->trashed())
                ->fillForm(fn (Tenant $record): array => $record->run(fn (): array => PaymentSettingsForm::fill()))
                ->schema(fn (Tenant $record): array => $record->run(fn (): array => PaymentSettingsForm::schema($record)))
                ->action(fn (Tenant $record, array $data) => self::run(function () use ($record, $data): void {
                    $record->run(fn () => PaymentSettingsForm::save($data, 'mountedActions.0.data.', auth()->user()));
                    self::log($record, 'payments_saved', 'Saved online payment settings');
                }, __('Saved'))),

            Action::make('startPlan')->label(__('Give plan / start trial'))->icon('lucide-badge-plus')->color('success')
                ->authorize(fn (): bool => self::can('tenants.change_plan') || self::can('tenants.give_comp_plan'))
                ->visible(fn (Tenant $record): bool => ! $record->trashed() && self::live($record) === null)
                ->modalDescription(__('This restaurant has no subscription. Start a free trial, or give a complimentary plan until a date.'))
                ->schema(fn (Tenant $record): array => [
                    Select::make('mode')->label(__('Start'))->required()->live()->default('trial')
                        ->options(array_filter(['trial' => self::can('tenants.change_plan') ? __('Free trial') : null, 'comp' => self::can('tenants.give_comp_plan') ? __('Complimentary plan') : null])),
                    Select::make('price')->label(__('Plan'))->required()->options(fn (): array => self::priceOptions($record->currency_code) ?: self::priceOptions()),
                    TextInput::make('days')->label(__('Trial days'))->numeric()->minValue(1)->maxValue(90)->default(14)->visible(fn (Get $get): bool => $get('mode') === 'trial'),
                    DatePicker::make('until')->label(__('Free until'))->minDate(now()->addDay())->default(now()->addMonths(3))->required(fn (Get $get): bool => $get('mode') === 'comp')->visible(fn (Get $get): bool => $get('mode') === 'comp'),
                    TextInput::make('reason')->label(__('Reason (logged)'))->maxLength(255)->required(fn (Get $get): bool => $get('mode') === 'comp')->visible(fn (Get $get): bool => $get('mode') === 'comp'),
                ])
                ->action(fn (Tenant $record, array $data) => self::run(function () use ($record, $data): void {
                    $price = PlanPrice::query()->with('plan')->findOrFail($data['price']);
                    if ($data['mode'] === 'comp') {
                        app(SubscriptionService::class)->giveComplimentary($record, $price, CarbonImmutable::parse($data['until'])->endOfDay(), (string) $data['reason'], auth()->user());
                    } else {
                        app(SubscriptionService::class)->startTrial($record, $price, (int) ($data['days'] ?: 14));
                    }
                    self::log($record, 'plan_started', $data['mode'] === 'comp' ? 'Gave complimentary plan '.$price->plan->name.' until '.CarbonImmutable::parse($data['until'])->format('M j, Y') : 'Started a '.(int) ($data['days'] ?: 14).'-day trial of '.$price->plan->name, ['price' => $price->id]);
                }, __('Plan started.'))),

            Action::make('changePlan')->label(__('Change plan'))->icon('lucide-arrow-left-right')
                ->authorize(fn (): bool => self::can('tenants.change_plan'))
                ->visible(fn (Tenant $record): bool => self::live($record) !== null)
                ->schema(fn (Tenant $record): array => [
                    Select::make('price')->label(__('New plan'))->required()->live()
                        ->options(fn (): array => collect(self::priceOptions(self::live($record)?->currency_code))->map(fn (string $label, int $id): string => $id === self::live($record)?->plan_price_id ? $label.' '.__('(current plan)') : $label)->all())
                        ->disableOptionWhen(fn ($value): bool => (int) $value === self::live($record)?->plan_price_id)
                        ->rule(fn () => fn (string $attribute, mixed $value, \Closure $fail) => (int) $value === self::live($record)?->plan_price_id ? $fail(__('This is already the current plan. Choose a different one.')) : null)
                        ->helperText(fn (Get $get): string => self::preview($record, (int) $get('price'))),
                    Toggle::make('charge')->label(__('Charge the difference now (proration)'))->default(true)
                        ->visible(fn (Get $get): bool => self::canProrate($record) && (int) $get('price') > 0 && (int) $get('price') !== self::live($record)?->plan_price_id),
                ])
                ->action(fn (Tenant $record, array $data) => self::run(function () use ($record, $data): void {
                    $s = self::live($record) ?? throw new BillingException(__('No live subscription.'));
                    app(SubscriptionService::class)->swap($s, PlanPrice::query()->with('plan')->findOrFail($data['price']), url('admin'), auth()->user(), self::canProrate($record) && (bool) ($data['charge'] ?? false));
                }, __('Plan changed.'))),

            Action::make('extendTrial')->label(__('Extend trial'))->icon('lucide-calendar-plus')
                ->authorize(fn (): bool => self::can('tenants.extend_trial'))
                ->visible(fn (Tenant $record): bool => self::live($record)?->status === SubscriptionStatus::Trialing)
                ->schema([TextInput::make('days')->label(__('Extra days'))->numeric()->required()->minValue(1)->maxValue(90)->default(7)])
                ->action(fn (Tenant $record, array $data) => self::run(fn () => app(SubscriptionService::class)->extendTrial(self::live($record), (int) $data['days'], auth()->user()), __('Trial extended.'))),

            Action::make('applyCoupon')->label(__('Apply coupon'))->icon('lucide-ticket-percent')
                ->authorize(fn (): bool => self::can('coupons.manage'))
                ->visible(fn (Tenant $record): bool => self::live($record) !== null)
                ->schema([Select::make('coupon')->label(__('Coupon'))->required()->searchable()
                    ->options(fn (): array => PlatformCoupon::query()->where('is_active', true)->get()->mapWithKeys(fn (PlatformCoupon $c): array => [$c->id => $c->code.' · '.$c->label()])->all())])
                ->action(fn (Tenant $record, array $data) => self::run(fn () => app(SubscriptionService::class)->applyCoupon(self::live($record), PlatformCoupon::query()->findOrFail($data['coupon']), auth()->user()), __('Coupon applied.'))),

            Action::make('giveComp')->label(__('Give complimentary plan'))->icon('lucide-gift')
                ->authorize(fn (): bool => self::can('tenants.give_comp_plan'))
                ->modalDescription(__('Ends the current subscription (also at Stripe/PayPal) and gives a free plan until the date. Can be changed later.'))
                ->schema(fn (Tenant $record): array => [
                    Select::make('price')->label(__('Plan'))->required()->options(fn (): array => self::priceOptions($record->currency_code) ?: self::priceOptions()),
                    DatePicker::make('until')->label(__('Free until'))->required()->minDate(now()->addDay())->default(now()->addMonths(3)),
                    TextInput::make('reason')->label(__('Reason (logged)'))->required()->maxLength(255),
                ])
                ->requiresConfirmation()
                ->action(fn (Tenant $record, array $data) => self::run(fn () => app(SubscriptionService::class)->giveComplimentary($record, PlanPrice::query()->with('plan')->findOrFail($data['price']), CarbonImmutable::parse($data['until'])->endOfDay(), $data['reason'], auth()->user()), __('Complimentary plan given.'))),

            Action::make('recordPayment')->label(__('Record manual payment'))->icon('lucide-landmark')
                ->authorize(fn (): bool => self::can('subscriptions.record_offline'))
                ->visible(fn (Tenant $record): bool => app(SubscriptionService::class)->current($record) !== null)
                ->schema([TextInput::make('reference')->label(__('Bank reference'))->required()->maxLength(80)])
                ->modalDescription(__('Records one period of the current plan as paid, issues an invoice and extends the plan.'))
                ->action(fn (Tenant $record, array $data) => self::run(fn () => app(SubscriptionService::class)->markPaidOffline(app(SubscriptionService::class)->current($record), $data['reference'], auth()->user()), __('Payment recorded.'))),

            Action::make('suspend')->label(__('Suspend'))->icon('lucide-pause')->color('danger')
                ->authorize(fn (): bool => self::can('tenants.suspend'))
                ->visible(fn (Tenant $record): bool => $record->status === TenantStatus::Active)
                ->modalDescription(__('The website shows "temporarily unavailable" and the owner gets an email with the reason. Reactivate any time.'))
                ->schema([Textarea::make('reason')->label(__('Reason shown to the owner'))->required()->maxLength(255)])
                ->action(fn (Tenant $record, array $data) => self::run(fn () => app(ChangeTenantStatus::class)->handle($record, TenantStatus::Suspended, auth()->user(), $data['reason']), __('Suspended.'))),

            // Go-live review: send a restaurant back with a reason; the owner fixes it and resubmits.
            Action::make('reject')->label(__('Reject'))->icon('lucide-x')->color('danger')
                ->authorize(fn (): bool => self::can('tenants.suspend'))
                ->visible(fn (Tenant $record): bool => $record->status === TenantStatus::PendingReview)
                ->schema([Textarea::make('reason')->label(__('Reason shown to the owner'))->required()->maxLength(255)])
                ->action(fn (Tenant $record, array $data) => self::run(fn () => app(ChangeTenantStatus::class)->handle($record, TenantStatus::Rejected, auth()->user(), $data['reason']), __('Sent back to the owner.'))),

            Action::make('reactivate')->label(__('Reactivate'))->icon('lucide-play')->color('success')
                ->authorize(fn (): bool => self::can('tenants.suspend'))
                ->visible(fn (Tenant $record): bool => in_array($record->status, [TenantStatus::Suspended, TenantStatus::PendingReview, TenantStatus::Rejected], true))
                ->requiresConfirmation()
                ->action(fn (Tenant $record) => self::run(fn () => app(ChangeTenantStatus::class)->handle($record, TenantStatus::Active, auth()->user()), __('Active again.'))),

            Action::make('resetOwner2fa')->label(__('Reset owner two-factor'))->icon('lucide-key-round')
                ->authorize(fn (): bool => self::can('users.reset_2fa'))
                ->visible(fn (Tenant $record): bool => $record->owner?->two_factor_confirmed_at !== null)
                ->schema([TextInput::make('reason')->label(__('Reason (logged)'))->required()->maxLength(255)])
                ->modalDescription(__('The owner must set up two-factor again at the next sign-in.'))
                ->action(fn (Tenant $record, array $data) => self::run(function () use ($record, $data): void {
                    app(ResetTwoFactor::class)->handle($record->owner, $data['reason'], auth()->user(), 'platform');
                    self::log($record, 'owner_2fa_reset', 'Reset the owner two-factor');
                }, __('Two-factor reset.'))),

            Action::make('resendVerification')->label(__('Resend verification email'))->icon('lucide-mail-check')
                ->authorize(fn (): bool => self::can('tenants.change_plan') || self::can('users.manage'))
                ->visible(fn (Tenant $record): bool => $record->owner !== null && ! $record->owner->hasVerifiedEmail())
                ->action(fn (Tenant $record) => self::run(function () use ($record): void {
                    $record->owner->sendEmailVerificationNotification();
                    self::log($record, 'verification_resent', 'Resent the owner verification email');
                }, __('Verification email sent.'))),

            Action::make('changeOwner')->label(__('Change owner'))->icon('lucide-user-round-cog')->color('warning')
                ->authorize(fn (): bool => self::can('users.manage'))
                ->schema([
                    TextInput::make('email')->label(__('New owner email'))->email()->required(),
                    TextInput::make('name')->label(__('Name (if they have no account yet)'))->maxLength(120),
                ])
                ->modalDescription(__('The new person becomes owner (and gets an email to set a password if new). The old owner stays as a staff member until removed.'))
                ->requiresConfirmation()
                ->action(fn (Tenant $record, array $data) => self::run(fn () => self::transferOwner($record, Str::lower(trim($data['email'])), $data['name'] ?? null), __('Owner changed.'))),

            Action::make('export')->label(__('Export data'))->icon('lucide-download')
                ->authorize(fn (): bool => self::can('tenants.export_data'))
                ->modalDescription(__('A zip with every table (menu, orders, customers…) is prepared on the queue. You get an email with a download link valid for 24 hours.'))
                ->requiresConfirmation()
                ->action(fn (Tenant $record) => self::run(function () use ($record): void {
                    $record->run(function (): void {
                        $export = DataExport::query()->create(['user_id' => auth()->id(), 'dataset' => DataExport::EVERYTHING, 'format' => 'zip', 'status' => 'queued']);
                        ExportRestaurantData::dispatch($export->id);
                    });
                    self::log($record, 'exported', 'Started a full data export');
                }, __('Export started. You will get an email.'))),

            Action::make('delete')->label(__('Delete'))->icon('lucide-trash-2')->color('danger')
                ->authorize(fn (): bool => self::can('tenants.delete'))
                ->visible(fn (Tenant $record): bool => ! $record->trashed())
                ->modalDescription(__('The website and back office go offline at once. It can be restored for 30 days; after that everything is deleted permanently.'))
                ->schema(fn (Tenant $record): array => [TextInput::make('confirm')->autocomplete('off')->extraInputAttributes(Autofill::IGNORE, merge: true)->label(__('Type :name to confirm', ['name' => $record->name]))->required()->in([$record->name])])
                ->action(fn (Tenant $record) => self::run(function () use ($record): void {
                    $record->delete();
                    self::log($record, 'deleted', 'Deleted (restorable for 30 days)');
                }, __('Deleted. Restorable for 30 days.'))),

            Action::make('restore')->label(__('Restore'))->icon('lucide-rotate-ccw')->color('success')
                ->authorize(fn (): bool => self::can('tenants.delete'))
                ->visible(fn (Tenant $record): bool => $record->trashed())
                ->requiresConfirmation()
                ->action(fn (Tenant $record) => self::run(function () use ($record): void {
                    $record->restore();
                    self::log($record, 'restored', 'Restored');
                }, __('Restored.'))),
        ];
    }

    /** "Upgrade: about +A$12.40 now for the 9 days left" */
    /** Only an active Stripe subscription can be charged a prorated difference right away. */
    public static function canProrate(Tenant $tenant): bool
    {
        $s = self::live($tenant);

        return $s !== null && ! $s->onTrial() && $s->gateway === GatewayKey::Stripe && app(SubscriptionService::class)->onGateway($s);
    }

    /** What happens when the plan changes, by subscription state and gateway. */
    public static function preview(Tenant $tenant, int $priceId): string
    {
        $s = self::live($tenant);
        $new = PlanPrice::query()->find($priceId);
        if ($s === null || $new === null) {
            return __('Pick a plan to see what happens.');
        }
        if ($new->id === $s->plan_price_id) {
            return __('This is the current plan.');
        }
        $newPrice = $new->amount()->format().' / '.$new->interval->value;
        if ($s->onTrial()) {
            return __('Trial: the plan changes now, first charge on :date at :price. Nothing is charged today.', ['date' => $s->trial_ends_at?->toFormattedDateString() ?? '—', 'price' => $newPrice]);
        }
        $service = app(SubscriptionService::class);
        if (! $service->onGateway($s)) {
            return __('No card or PayPal on file (:gateway): the plan changes now and no charge is taken automatically. Record a manual payment for the new price if needed.', ['gateway' => $s->gateway->value]);
        }
        $diff = SubscriptionService::monthly($new) - SubscriptionService::monthly($s->planPrice);
        if ($diff <= 0) {
            return __('Downgrade: applies at the end of the paid period (:date), nothing is charged.', ['date' => $s->current_period_ends_at?->toFormattedDateString() ?? '—']);
        }
        if ($s->gateway === GatewayKey::PayPal) {
            return __('PayPal: the payer must approve the new plan in PayPal. It changes after they approve; PayPal handles any charge.');
        }
        if ($s->current_period_ends_at === null || $s->current_period_starts_at === null) {
            return __('Upgrade: applies now.');
        }
        $daysLeft = max(0, now()->diffInDays($s->current_period_ends_at));
        $period = max(1, $s->current_period_starts_at->diffInDays($s->current_period_ends_at));
        $amount = (new Money((int) round($diff * min(1, $daysLeft / 30) * ($period > 40 ? 12 * 30 / $period : 1)), $s->currency_code))->format();

        return __('Upgrade: about :amount now for the :n days left (Stripe calculates the exact amount). Off = no charge until renewal.', ['amount' => $amount, 'n' => (int) $daysLeft]);
    }

    private static function transferOwner(Tenant $tenant, string $email, ?string $name): void
    {
        $user = User::query()->where('email', $email)->first();
        $new = $user === null;
        $user ??= User::query()->create(['name' => $name ?: Str::before($email, '@'), 'email' => $email, 'password' => Str::password(40)]);

        DB::transaction(function () use ($tenant, $user): void {
            $old = $tenant->owner_id;
            $tenant->forceFill(['owner_id' => $user->id])->save();
            $tenant->run(function () use ($user): void {
                if (! Membership::query()->where('user_id', $user->id)->exists()) {
                    (new Membership)->forceFill(['user_id' => $user->id, 'status' => MembershipStatus::Active])->save();
                }
                $user->unsetRelation('roles')->syncRoles(['owner']);
            });
            self::log($tenant, 'owner_changed', 'Changed owner to '.$user->email, ['from_user_id' => $old, 'to_user_id' => $user->id]);
        });

        if ($new) {
            OwnerInvite::send($user->email, $tenant->name);
        }
    }

    /** Monthly recurring revenue of one restaurant, formatted (0 when trialing or comp). */
    public static function mrr(Tenant $tenant): string
    {
        $s = self::live($tenant);
        if ($s === null || $s->status === SubscriptionStatus::Trialing) {
            return '—';
        }

        return (new Money((int) round(SubscriptionService::monthly($s->planPrice) === 0.0 ? 0 : ($s->interval->value === 'yearly' ? $s->amount_minor / 12 : $s->amount_minor)), $s->currency_code))->format();
    }

    public static function planLabel(Tenant $tenant): string
    {
        $s = $tenant->liveSubscription;
        if ($s === null) {
            return __('No plan');
        }
        $plan = $s->plan;

        return ($plan->name ?? '?').($plan?->type === 'complimentary' ? ' · '.__('Comp') : '');
    }
}
