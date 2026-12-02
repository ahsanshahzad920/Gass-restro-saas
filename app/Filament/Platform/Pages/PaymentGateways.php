<?php

declare(strict_types=1);

namespace App\Filament\Platform\Pages;

use App\Billing\BillingException;
use App\Billing\Gateways;
use App\Enums\PaymentGateway as GatewayKey;
use App\Filament\Platform\Concerns\HasPlatformPermission;
use App\Models\PlatformGateway;
use App\Models\User;
use App\Models\WebhookEvent;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use UnitEnum;

/**
 * Stripe and PayPal credentials for subscription billing, stored encrypted in platform_gateways.
 * Empty fields keep the saved value (or the .env value). Secrets are never shown again.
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
        foreach (self::FIELDS as $gateway => $fields) {
            $row = PlatformGateway::query()->firstOrCreate(['gateway' => $gateway], ['is_enabled' => true, 'is_test_mode' => true]);
            $state[$gateway] = ['is_enabled' => $row->is_enabled, 'is_test_mode' => $row->is_test_mode];
            foreach ($fields as $field => $secret) {
                $state[$gateway][$field] = $secret || ! (auth()->user()?->canPlatform('gateways.view_keys') ?? false) ? null : ($row->credentials[$field] ?? null);
            }
        }
        $this->form->fill($state);
    }

    public function form(Schema $schema): Schema
    {
        $saved = fn (string $gateway, string $field): string => (app(Gateways::class)->credentials(GatewayKey::from($gateway))[$field] ?? '') !== '' ? __('Saved. Leave empty to keep it.') : __('Not set');

        return $schema->statePath('data')->components([
            Section::make('Stripe')->columns(2)->description(self::lastHook('stripe').' · '.__('Webhook URL: :url · events: checkout.session.completed, customer.subscription.*, invoice.paid, invoice.payment_failed, charge.refunded', ['url' => route('webhooks.billing', 'stripe')]))->schema([
                Toggle::make('stripe.is_enabled')->label(__('Offer card payments')),
                Toggle::make('stripe.is_test_mode')->label(__('Test mode'))->helperText(__('Use sk_test_ keys in test mode.')),
                TextInput::make('stripe.key')->label(__('Publishable key'))->maxLength(255)->visible(fn (): bool => auth()->user()?->canPlatform('gateways.view_keys') ?? false),
                TextInput::make('stripe.secret')->label(__('Secret key'))->password()->revealable()->maxLength(255)->placeholder($saved('stripe', 'secret')),
                TextInput::make('stripe.webhook_secret')->label(__('Webhook signing secret'))->password()->revealable()->maxLength(255)->placeholder($saved('stripe', 'webhook_secret')),
            ]),
            Section::make('PayPal')->columns(2)->description(self::lastHook('paypal').' · '.__('Webhook URL: :url · events: BILLING.SUBSCRIPTION.*, PAYMENT.SALE.COMPLETED, PAYMENT.SALE.REFUNDED, PAYMENT.SALE.REVERSED', ['url' => route('webhooks.billing', 'paypal')]))->schema([
                Toggle::make('paypal.is_enabled')->label(__('Offer PayPal')),
                Toggle::make('paypal.is_test_mode')->label(__('Sandbox')),
                TextInput::make('paypal.client_id')->label(__('Client ID'))->maxLength(255)->visible(fn (): bool => auth()->user()?->canPlatform('gateways.view_keys') ?? false),
                TextInput::make('paypal.secret')->label(__('Secret'))->password()->revealable()->maxLength(255)->placeholder($saved('paypal', 'secret')),
                TextInput::make('paypal.webhook_id')->label(__('Webhook ID'))->maxLength(255)->visible(fn (): bool => auth()->user()?->canPlatform('gateways.view_keys') ?? false),
            ]),
        ]);
    }

    private static function lastHook(string $gateway): string
    {
        $at = WebhookEvent::query()->where('gateway', $gateway)->max('created_at');

        return $at ? __('Last webhook received :t', ['t' => CarbonImmutable::parse($at)->diffForHumans()]) : __('No webhook received yet');
    }

    public function save(): void
    {
        $me = auth()->user();
        abort_unless($me instanceof User && $me->canPlatform('gateways.update'), 403, __('You do not have permission to change payment gateways.'));
        $viewKeys = $me->canPlatform('gateways.view_keys');
        $state = $this->form->getState();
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
            $changed = array_keys(array_diff_assoc(array_map('strval', array_filter($creds, fn ($v) => $v !== null)), array_map('strval', array_filter($row->credentials ?? [], fn ($v) => $v !== null))));
            $row->forceFill(['is_enabled' => (bool) $state[$gateway]['is_enabled'], 'is_test_mode' => (bool) $state[$gateway]['is_test_mode'], 'credentials' => $creds])->save();
            foreach ($changed as $field) {
                activity('platform')->causedBy(auth()->user())->event('gateway.credential_changed')->withProperties(['gateway' => $gateway, 'field' => $field])->log(ucfirst($gateway).' '.str_replace('_', ' ', $field).' changed');
            }
        }
        activity('platform')->causedBy(auth()->user())->event('gateways.updated')->log('Updated payment gateway settings');

        Notification::make()->title(__('Saved.'))->success()->send();
        $this->mount();
    }

    protected function getHeaderActions(): array
    {
        return array_map(fn (GatewayKey $key): Action => Action::make('test'.$key->name)->authorize(fn (): bool => auth()->user()?->canPlatform('gateways.test') ?? false)->label(__('Test :gateway', ['gateway' => $key->name]))->icon('lucide-activity')->color('gray')
            ->action(function () use ($key): void {
                try {
                    Notification::make()->title(__('Connected: :account', ['account' => app(Gateways::class)->get($key)->testConnection()]))->success()->send();
                } catch (BillingException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                }
            }), Gateways::SUPPORTED);
    }
}
