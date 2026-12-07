<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Pages;

use App\Enums\TenantRole;
use App\Filament\Restaurant\Concerns\Money;
use App\Filament\Support\Autofill;
use App\Models\Branch;
use App\Models\Integration;
use App\Models\User;
use App\Support\Delivery\UberDirect;
use App\Support\Payments\PaymentException;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Website delivery with the restaurant's own Uber Direct account, per branch: keys (encrypted,
 * tested on save), who pays the fee, minimum order, free delivery above an amount, when to book.
 *
 * @property-read Schema $form
 */
class DeliverySettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'lucide-truck';

    protected static string|UnitEnum|null $navigationGroup = 'Team & Settings';

    protected static ?int $navigationSort = 118;

    protected static ?string $slug = 'delivery';

    protected string $view = 'filament.restaurant.form-page';

    /** @var array<string, mixed> */
    public array $data = [];

    public ?int $branch = null;

    public static function getNavigationLabel(): string
    {
        return __('Delivery (Uber Direct)');
    }

    public function getTitle(): string
    {
        return __('Delivery (Uber Direct)');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('integrations.manage') ?? false;
    }

    /** Keys are for the owner (and super-admins) only; managers see the delivery rules. */
    public static function canEditKeys(): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($user->hasRole(TenantRole::Owner->value) || $user->isSuperAdmin());
    }

    /** @return array<int, string> */
    public function branchOptions(): array
    {
        return Branch::query()->where('is_active', true)->orderByDesc('is_default')->pluck('name', 'id')->all();
    }

    public function mount(): void
    {
        $this->branch = (int) array_key_first($this->branchOptions());
        $this->load();
    }

    public function updatedBranch(): void
    {
        $this->load();
    }

    private function integration(): Integration
    {
        return Integration::query()->where('provider', UberDirect::PROVIDER)->where('branch_id', $this->branch)->first()
            ?? (new Integration)->forceFill(['provider' => UberDirect::PROVIDER, 'branch_id' => $this->branch, 'driver' => 'live', 'is_enabled' => false, 'config' => []]);
    }

    private function load(): void
    {
        $c = (array) $this->integration()->config;
        $this->form->fill([
            'is_enabled' => $this->integration()->is_enabled, 'test_mode' => ($c['test_mode'] ?? '1') === '1',
            'customer_id' => static::canEditKeys() ? ($c['customer_id'] ?? null) : null, 'client_id' => static::canEditKeys() ? ($c['client_id'] ?? null) : null, 'client_secret' => null, 'signing_key' => null,
            'min_order_minor' => $c['min_order_minor'] ?? null, 'fee_payer' => $c['fee_payer'] ?? 'customer', 'free_over_minor' => $c['free_over_minor'] ?? null,
            'dispatch' => $c['dispatch'] ?? 'ready',
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $i = $this->integration();
        $c = (array) $i->config;
        $hint = fn (string $k): string => filled($c[$k] ?? null) ? __('Saved (ends :hint). Leave empty to keep it.', ['hint' => '…'.substr((string) $c[$k], -4)]) : __('Saved encrypted.');
        $status = match ($c['status'] ?? null) {
            'connected' => __('Status: Connected'), 'invalid' => __('Status: Invalid keys').(filled($c['error'] ?? null) ? ' · '.$c['error'] : ''), default => __('Status: Not set'),
        };
        $reason = ($branch = Branch::query()->find($this->branch)) !== null ? app(UberDirect::class)->unavailableReason($branch) : null;

        return $schema->statePath('data')->components([
            Section::make(__('Uber Direct account'))->description($status.($reason && ($c['status'] ?? null) === 'connected' ? ' · '.$reason : '').(static::canEditKeys() ? '' : ' · '.__('Only the owner can see and change the keys.')))->columns(2)->schema([
                Toggle::make('is_enabled')->label(__('Offer delivery on the website')),
                Toggle::make('test_mode')->visible(static::canEditKeys())->label(__('Test mode (robo courier, nothing is really delivered)')),
                TextInput::make('customer_id')->visible(static::canEditKeys())->label(__('Customer ID'))->autocomplete('off')->extraInputAttributes(Autofill::IGNORE, merge: true),
                TextInput::make('client_id')->visible(static::canEditKeys())->label(__('Client ID'))->autocomplete('off')->extraInputAttributes(Autofill::IGNORE, merge: true),
                TextInput::make('client_secret')->visible(static::canEditKeys())->label(__('Client secret'))->password()->revealable()->autocomplete('new-password')->helperText($hint('client_secret'))->extraInputAttributes(Autofill::IGNORE, merge: true),
                TextInput::make('signing_key')->visible(static::canEditKeys())->label(__('Webhook signing key'))->password()->revealable()->autocomplete('new-password')->helperText($hint('signing_key'))->extraInputAttributes(Autofill::IGNORE, merge: true),
                TextInput::make('webhook_url')->visible(static::canEditKeys())->label(__('Webhook URL (paste in Uber Direct → Developer → Webhooks)'))->disabled()->dehydrated(false)->columnSpanFull()
                    ->formatStateUsing(fn (): string => $i->exists ? rtrim((string) config('app.url'), '/').'/webhooks/uber-direct/'.$i->ulid : __('Shown after the first save')),
            ]),
            Section::make(__('Delivery rules'))->columns(2)->schema([
                Money::field('min_order_minor', 'Minimum order for delivery'),
                Select::make('fee_payer')->label(__('Who pays the delivery fee'))->native()->selectablePlaceholder(false)
                    ->options(['customer' => __('The customer'), 'restaurant' => __('The restaurant'), 'split' => __('Half each')]),
                Money::field('free_over_minor', 'Free delivery above'),
                Select::make('dispatch')->label(__('Book the courier'))->native()->selectablePlaceholder(false)
                    ->options(['ready' => __('When the kitchen marks the order Ready'), 'immediate' => __('As soon as the order is paid')]),
            ]),
        ]);
    }

    public function intro(): string
    {
        return __('Uber couriers deliver your own website orders; Uber charges your Uber Direct account. Delivery shows at checkout only when this is connected, the branch has an address and online payment is set up.');
    }

    public function save(): void
    {
        $state = $this->form->getState();
        $i = $this->integration();
        $c = (array) $i->config;
        $keys = static::canEditKeys();
        foreach ($keys ? ['customer_id', 'client_id'] : [] as $k) {
            $c[$k] = trim((string) ($state[$k] ?? ''));
        }
        foreach ($keys ? ['client_secret', 'signing_key'] : [] as $k) {
            if (filled($state[$k] ?? null)) {
                $c[$k] = trim((string) $state[$k]);
            }
        }
        if ($keys) {
            $c['test_mode'] = ! empty($state['test_mode']) ? '1' : '0';
        }
        foreach (['min_order_minor', 'free_over_minor'] as $k) {
            $c[$k] = filled($state[$k] ?? null) ? (string) (int) $state[$k] : null;
        }
        $c['fee_payer'] = (string) ($state['fee_payer'] ?? 'customer');
        $c['dispatch'] = (string) ($state['dispatch'] ?? 'ready');

        if ($keys) {
            $c['status'] = 'not_set';
            $c['error'] = null;
        }
        if ($keys && filled($c['customer_id']) && filled($c['client_id']) && filled($c['client_secret'] ?? null)) {
            try {
                $i->forceFill(['config' => $c]);
                app(UberDirect::class)->client($i)->test();
                $c['status'] = 'connected';
            } catch (PaymentException $e) {
                $c['status'] = 'invalid';
                $c['error'] = mb_substr($e->getMessage(), 0, 200);
            }
        }
        $i->forceFill(['is_enabled' => (bool) ($state['is_enabled'] ?? false), 'driver' => 'live', 'config' => $c])->save();
        activity('settings')->causedBy(auth()->user())->performedOn($i)->event('delivery.saved')
            ->withProperties(['provider' => UberDirect::PROVIDER, 'status' => $c['status'], 'enabled' => $i->is_enabled])->log('Uber Direct settings saved');

        $this->load();
        $this->dispatch('form-saved');
        if (($c['status'] ?? null) === 'invalid' && $keys) {
            throw ValidationException::withMessages(['data.client_secret' => __('Invalid keys: :reason', ['reason' => $c['error']])]);
        }
        Notification::make()->success()->title(__('Saved'))->send();
    }
}
