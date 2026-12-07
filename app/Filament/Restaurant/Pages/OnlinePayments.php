<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Pages;

use App\Enums\TenantRole;
use App\Filament\Support\PaymentSettingsForm;
use App\Models\User;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use UnitEnum;

/**
 * The restaurant's own Stripe and PayPal accounts (money goes straight to the restaurant). Owner only.
 *
 * @property-read Schema $form
 */
class OnlinePayments extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'lucide-credit-card';

    protected static string|UnitEnum|null $navigationGroup = 'Team & Settings';

    protected static ?int $navigationSort = 65;

    protected static ?string $slug = 'online-payments';

    protected string $view = 'filament.restaurant.form-page';

    /** @var array<string, mixed> */
    public array $data = [];

    public static function getNavigationLabel(): string
    {
        return __('Online payments');
    }

    public function getTitle(): string
    {
        return __('Online payments');
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->hasRole(TenantRole::Owner->value);
    }

    public function mount(): void
    {
        $this->form->fill(PaymentSettingsForm::fill());
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components(PaymentSettingsForm::schema());
    }

    public function intro(): string
    {
        return __('Use your own Stripe and PayPal Business accounts: payments go straight to you. We test the keys and set up the webhook when you save.');
    }

    public function save(): void
    {
        PaymentSettingsForm::save($this->form->getState(), by: auth()->user());
        $this->form->fill(PaymentSettingsForm::fill());
        $this->dispatch('form-saved');
        Notification::make()->success()->title(__('Saved'))->send();
    }
}
