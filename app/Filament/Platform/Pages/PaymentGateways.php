<?php

declare(strict_types=1);

namespace App\Filament\Platform\Pages;

use App\Billing\BillingException;
use App\Billing\Gateways;
use App\Enums\PaymentGateway as GatewayKey;
use App\Filament\Platform\Concerns\HasPlatformPermission;
use App\Filament\Support\Autofill;
use App\Models\PlatformGateway;
use App\Models\User;
use App\Models\WebhookEvent;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Stripe and PayPal credentials for subscription billing, stored encrypted in platform_gateways.
 * Secrets are never rendered back: a saved secret shows "•••• saved (ends with abcd)" and a Replace button;
 * an empty field keeps the saved value. Fields carry autocomplete hints so password managers never fill them.
 * A gateway is offered only after its credentials are saved and "Test" passed (Gateways::available()).
 *
 * @property-read Schema $form
 */
class PaymentGateways extends Page
{
    use HasPlatformPermission;

    protected static ?string $permission = 'gateways.access';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-plug';

    protected static string|UnitEnum|null $navigationGroup = 'Billing';

    protected static ?int $navigationSort = 50;

    protected static ?string $slug = 'gateways';

    protected string $view = 'filament.restaurant.form-page';

    /** @var array<string, mixed> */
    public array $data = [];

    /** Field => secret? per gateway. */
    private const array FIELDS = [
        'stripe' => ['key' => false, 'secret' => true, 'webhook_secret' => true],
        'paypal' => ['client_id' => false, 'secret' => true, 'webhook_id' => false],
    ];

    public static function getNavigationLabel(): string
    {
        return __('Payment gateways');
    }

    public function getTitle(): string
    {
        return __('Payment gateways');
    }

    public function mount(): void
    {
        $state = [];
        $viewKeys = auth()->user()?->canPlatform('gateways.view_keys') ?? false;
        foreach (self::FIELDS as $gateway => $fields) {
            $row = PlatformGateway::query()->firstOrCreate(['gateway' => $gateway], ['is_enabled' => false, 'is_test_mode' => true]);
            $state[$gateway] = ['is_enabled' => $row->is_enabled && $row->last_test_ok, 'is_test_mode' => $row->is_test_mode];
            foreach ($fields as $field => $secret) {
                $state[$gateway][$field] = $secret || ! $viewKeys ? null : ($row->credentials[$field] ?? null);
                if ($secret) {
                    $state[$gateway][$field.'_replace'] = false;
                }
            }
        }
        $this->form->fill($state);
    }

    public function form(Schema $schema): Schema
    {
        $viewKeys = fn (): bool => auth()->user()?->canPlatform('gateways.view_keys') ?? false;

        return $schema->statePath('data')->components([
            Section::make('Stripe')->columns(2)->description(self::lastHook('stripe').' · '.__('Webhook URL: :url · events: checkout.session.completed, customer.subscription.*, invoice.paid, invoice.payment_failed, charge.refunded', ['url' => route('webhooks.billing', 'stripe')]))->schema([
                $this->offerToggle('stripe', __('Offer card payments')),
                Toggle::make('stripe.is_test_mode')->label(__('Test mode'))->helperText(__('Test mode needs pk_test_ / sk_test_ keys; live mode needs pk_live_ / sk_live_.')),
                TextInput::make('stripe.key')->label(__('Publishable key'))->autocomplete('off')->extraInputAttributes(Autofill::IGNORE, merge: true)->extraInputAttributes(['name' => 'stripe_publishable_key'], merge: true)->maxLength(255)->placeholder('pk_test_…')->visible($viewKeys),
                ...$this->secretField('stripe', 'secret', __('Secret key'), 'sk_test_… / rk_test_…'),
                ...$this->secretField('stripe', 'webhook_secret', __('Webhook signing secret'), 'whsec_…'),
            ]),
            Section::make('PayPal')->columns(2)->description(self::lastHook('paypal').' · '.__('Webhook URL: :url · events: BILLING.SUBSCRIPTION.*, PAYMENT.SALE.COMPLETED, PAYMENT.SALE.REFUNDED', ['url' => route('webhooks.billing', 'paypal')]))->schema([
                $this->offerToggle('paypal', __('Offer PayPal')),
                Toggle::make('paypal.is_test_mode')->label(__('Sandbox')),
                TextInput::make('paypal.client_id')->label(__('Client ID'))->autocomplete('off')->extraInputAttributes(Autofill::IGNORE, merge: true)->extraInputAttributes(['name' => 'paypal_rest_client_id'], merge: true)->maxLength(255)->visible($viewKeys),
                ...$this->secretField('paypal', 'secret', __('Secret'), ''),
                TextInput::make('paypal.webhook_id')->label(__('Webhook ID'))->autocomplete('off')->extraInputAttributes(Autofill::IGNORE, merge: true)->extraInputAttributes(['name' => 'paypal_webhook_id'], merge: true)->maxLength(255)->visible($viewKeys),
            ]),
        ]);
    }

    private function offerToggle(string $gateway, string $label): Toggle
    {
        $row = PlatformGateway::query()->where('gateway', $gateway)->first();
        $ready = $row !== null && $row->last_test_ok;

        return Toggle::make($gateway.'.is_enabled')->label($label)->disabled(! $ready)
            ->helperText($ready
                ? __('Test passed :t.', ['t' => $row->last_tested_at?->diffForHumans() ?? ''])
                : __('Save the credentials and run "Test :gateway" first. Until the test passes this gateway is not offered.', ['gateway' => ucfirst($gateway)]));
    }

    /**
     * A saved secret shows as "•••• saved (ends with abcd)" with a Replace button; the real input appears empty.
     *
     * @return list<TextInput|Hidden>
     */
    private function secretField(string $gateway, string $field, string $label, string $placeholder): array
    {
        $saved = (string) (app(Gateways::class)->credentials(GatewayKey::from($gateway))[$field] ?? '');
        $hasSaved = $saved !== '';
        $replacing = fn (Get $get): bool => (bool) $get("{$gateway}.{$field}_replace");

        return [
            Hidden::make("{$gateway}.{$field}_replace")->dehydrated(false),
            TextInput::make("{$gateway}.{$field}_saved")->label($label)->dehydrated(false)->readOnly()->autocomplete('off')->extraInputAttributes(Autofill::IGNORE, merge: true)
                ->placeholder(__('•••• saved (ends with :end)', ['end' => mb_substr($saved, -4)]))
                ->visible(fn (Get $get): bool => $hasSaved && ! $replacing($get))
                ->suffixAction(Action::make("replace_{$gateway}_{$field}")->label(__('Replace'))->button()->size('xs')
                    ->visible(fn (): bool => auth()->user()?->canPlatform('gateways.update') ?? false)
                    ->action(fn (Set $set) => $set("{$gateway}.{$field}_replace", true))),
            TextInput::make("{$gateway}.{$field}")->label($label)->password()->revealable()->autocomplete('new-password')->extraInputAttributes(Autofill::IGNORE, merge: true)->extraInputAttributes(['name' => "{$gateway}_{$field}_value", 'id' => "{$gateway}-{$field}-value"], merge: true)
                ->maxLength(255)->placeholder($placeholder)
                ->helperText($hasSaved ? __('Leave empty to keep the saved value.') : null)
                ->visible(fn (Get $get): bool => ! $hasSaved || $replacing($get)),
        ];
    }

    private static function lastHook(string $gateway): string
    {
        $at = WebhookEvent::query()->where('gateway', $gateway)->max('created_at');

        return $at ? __('Last webhook received :t', ['t' => CarbonImmutable::parse($at)->diffForHumans()]) : __('No webhook received yet');
    }

    /**
     * Format rules for credentials (effective values = new input or the saved value).
     *
     * @param  array<string, mixed>  $c
     * @return array<string, string> field => message
     */
    private static function invalid(string $gateway, array $c, bool $test): array
    {
        $errors = [];
        $mode = $test ? 'test' : 'live';
        $val = fn (string $f): string => trim((string) ($c[$f] ?? ''));
        if ($gateway === 'stripe') {
            if ($val('key') !== '' && preg_match('/^pk_(test|live)_[A-Za-z0-9]+$/', $val('key')) !== 1) {
                $errors['key'] = __('A Stripe publishable key starts with pk_test_ or pk_live_.');
            } elseif ($val('key') !== '' && ! str_starts_with($val('key'), "pk_{$mode}_")) {
                $errors['key'] = __('Test mode is :mode, so the publishable key must start with pk_:mode_.', ['mode' => $mode]);
            }
            if ($val('secret') !== '' && preg_match('/^(sk|rk)_(test|live)_[A-Za-z0-9]+$/', $val('secret')) !== 1) {
                $errors['secret'] = __('A Stripe secret key starts with sk_test_, sk_live_, rk_test_ or rk_live_.');
            } elseif ($val('secret') !== '' && preg_match("/^(sk|rk)_{$mode}_/", $val('secret')) !== 1) {
                $errors['secret'] = __('Test mode is :mode, so the secret key must start with sk_:mode_ (or rk_:mode_).', ['mode' => $mode]);
            }
            if ($val('webhook_secret') !== '' && preg_match('/^whsec_[A-Za-z0-9]+$/', $val('webhook_secret')) !== 1) {
                $errors['webhook_secret'] = __('A Stripe webhook signing secret starts with whsec_.');
            }
        }
        if ($gateway === 'paypal') {
            foreach (['client_id' => __('Client ID'), 'secret' => __('Secret')] as $f => $label) {
                if ($val($f) !== '' && (filter_var($val($f), FILTER_VALIDATE_EMAIL) !== false || str_contains($val($f), '@') || mb_strlen($val($f)) < 20 || preg_match('/\s/', $val($f)) === 1)) {
                    $errors[$f] = __('That does not look like a PayPal :label (at least 20 characters, no spaces, not an email address).', ['label' => $label]);
                }
            }
        }

        return $errors;
    }

    public function save(): void
    {
        $me = auth()->user();
        abort_unless($me instanceof User && $me->canPlatform('gateways.update'), 403, __('You do not have permission to change payment gateways.'));
        $viewKeys = $me->canPlatform('gateways.view_keys');
        $state = $this->form->getState();

        $updates = [];
        $errors = [];
        foreach (self::FIELDS as $gateway => $fields) {
            $row = PlatformGateway::query()->where('gateway', $gateway)->firstOrFail();
            $creds = $row->credentials ?? [];
            foreach ($fields as $field => $secret) {
                $value = trim((string) ($state[$gateway][$field] ?? ''));
                if (! $secret && ! $viewKeys) {
                    continue; // hidden from this person, so not in the form: keep the saved value
                }
                if ($value !== '' || ! $secret) {
                    $creds[$field] = $value === '' ? null : $value;
                }
            }
            $test = (bool) $state[$gateway]['is_test_mode'];
            foreach (self::invalid($gateway, $creds, $test) as $field => $message) {
                $errors["data.{$gateway}.{$field}"] = $message;
            }
            $updates[$gateway] = [$row, $creds, $test];
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        foreach ($updates as $gateway => [$row, $creds, $test]) {
            $changed = array_keys(array_diff_assoc(array_map('strval', array_filter($creds, fn ($v) => $v !== null)), array_map('strval', array_filter($row->credentials ?? [], fn ($v) => $v !== null))));
            $removed = array_keys(array_diff_key(array_filter($row->credentials ?? [], fn ($v) => $v !== null), array_filter($creds, fn ($v) => $v !== null)));
            $retest = $changed !== [] || $removed !== [] || $test !== $row->is_test_mode;
            $ok = $row->last_test_ok && ! $retest;
            $row->forceFill([
                'is_enabled' => $ok && (bool) $state[$gateway]['is_enabled'],
                'is_test_mode' => $test,
                'credentials' => $creds,
                'last_test_ok' => $ok,
                'last_tested_at' => $retest ? null : $row->last_tested_at,
            ])->save();
            foreach ([...$changed, ...$removed] as $field) {
                activity('platform')->causedBy($me)->event('gateway.credential_changed')->withProperties(['gateway' => $gateway, 'field' => $field])->log(ucfirst($gateway).' '.str_replace('_', ' ', $field).' changed');
            }
        }
        activity('platform')->causedBy($me)->event('gateways.updated')->log('Updated payment gateway settings');

        Notification::make()->title(__('Saved.'))->body(collect($updates)->contains(fn (array $u): bool => ! $u[0]->fresh()?->last_test_ok) ? __('Run "Test" for each gateway you want to offer.') : null)->success()->send();
        $this->mount();
    }

    protected function getHeaderActions(): array
    {
        return array_map(fn (GatewayKey $key): Action => Action::make('test'.$key->name)->authorize(fn (): bool => auth()->user()?->canPlatform('gateways.test') ?? false)->label(__('Test :gateway', ['gateway' => $key->name]))->icon('lucide-activity')->color('gray')
            ->action(function () use ($key): void {
                $row = PlatformGateway::query()->where('gateway', $key->value)->first();
                try {
                    $account = app(Gateways::class)->get($key)->testConnection();
                    $row?->forceFill(['last_test_ok' => true, 'last_tested_at' => now()])->save();
                    activity('platform')->causedBy(auth()->user())->event('gateway.tested')->withProperties(['gateway' => $key->value, 'ok' => true])->log($key->name.' connection test passed');
                    Notification::make()->title(__('Connected: :account', ['account' => $account]))->body(__('You can now switch on "Offer" and save.'))->success()->send();
                } catch (BillingException $e) {
                    $row?->forceFill(['last_test_ok' => false, 'is_enabled' => false, 'last_tested_at' => now()])->save();
                    activity('platform')->causedBy(auth()->user())->event('gateway.tested')->withProperties(['gateway' => $key->value, 'ok' => false])->log($key->name.' connection test failed');
                    Notification::make()->title($e->getMessage())->danger()->send();
                }
                $this->mount();
            }), Gateways::SUPPORTED);
    }
}
