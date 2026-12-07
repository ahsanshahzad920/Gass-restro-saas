<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Enums\PaymentGateway as Key;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Payments\RestaurantPayments;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Illuminate\Validation\ValidationException;

/**
 * The restaurant's own Stripe and PayPal keys and "Pay at pickup". Used by the owner's Payments page
 * and by the super-admin restaurant page (run inside the restaurant). Secrets are never put back in
 * the form: only their last 4 characters are shown.
 */
final class PaymentSettingsForm
{
    /**
     * @param  Tenant|null  $tenant  the restaurant, when the form is shown outside it (super-admin page)
     * @return list<Section>
     */
    public static function schema(?Tenant $tenant = null): array
    {
        $p = app(RestaurantPayments::class);
        $status = function (Key $key) use ($p): string {
            $row = $p->row($key);

            return match ($row->status) {
                RestaurantPayments::CONNECTED => __('Status: Connected').($row->account_name ? ' · '.$row->account_name : '').($row->webhook_error ? ' · '.__('Webhook not registered: :e', ['e' => $row->webhook_error]) : ''),
                RestaurantPayments::INVALID => __('Status: Invalid keys'),
                default => __('Status: Not set'),
            };
        };
        $secret = fn (string $path, string $label, Key $key, string $field) => TextInput::make($path)->label($label)->password()->revealable()
            ->autocomplete('new-password')->extraInputAttributes(Autofill::IGNORE, merge: true)
            ->placeholder($p->hint($key, $field) ?? '')->helperText($p->hint($key, $field) ? __('Saved (ends :hint). Leave empty to keep it.', ['hint' => $p->hint($key, $field)]) : __('Saved encrypted.'));

        // "Remove keys" (with confirmation): webhook deleted in the provider account, keys forgotten, audit-logged.
        $remove = fn (Key $key) => Action::make('remove'.$key->value)->label(__('Remove keys'))->icon('lucide-trash-2')->color('danger')->size('sm')
            ->requiresConfirmation()->modalDescription(__('The keys are deleted and payments with this method stop until new keys are saved.'))
            ->visible($p->hint($key, 'secret') !== null)
            ->action(function ($livewire) use ($key, $tenant): void {
                $tenant !== null ? $tenant->run(fn () => app(RestaurantPayments::class)->remove($key, auth()->user())) : app(RestaurantPayments::class)->remove($key, auth()->user());
                Notification::make()->success()->title(__('Keys removed'))->send();
                $livewire->redirect(url()->previous());
            });

        return [
            Section::make(__('Card, Apple Pay and Google Pay (Stripe)'))->description($status(Key::Stripe))->headerActions([$remove(Key::Stripe)])->columns(2)->schema([
                Toggle::make('stripe.is_enabled')->label(__('Take card payments')),
                Toggle::make('stripe.is_test_mode')->label(__('Test mode')),
                TextInput::make('stripe.publishable')->label(__('Publishable key'))->placeholder('pk_test_…')->autocomplete('off')->extraInputAttributes(Autofill::IGNORE, merge: true),
                $secret('stripe.secret', __('Secret key'), Key::Stripe, 'secret'),
            ]),
            Section::make(__('PayPal'))->description($status(Key::PayPal))->headerActions([$remove(Key::PayPal)])->columns(2)->schema([
                Toggle::make('paypal.is_enabled')->label(__('Take PayPal payments')),
                Toggle::make('paypal.is_test_mode')->label(__('Sandbox')),
                TextInput::make('paypal.client_id')->label(__('Client ID'))->autocomplete('off')->extraInputAttributes(Autofill::IGNORE, merge: true),
                $secret('paypal.secret', __('Secret'), Key::PayPal, 'secret'),
            ]),
            Section::make(__('Pay at pickup / at the table'))->schema([
                Toggle::make('offline.is_enabled')->label(__('Customers can pay at pickup or at their table')),
            ]),
        ];
    }

    /** @return array<string, mixed> form state (no secrets) */
    public static function fill(): array
    {
        $p = app(RestaurantPayments::class);
        $stripe = $p->row(Key::Stripe);
        $paypal = $p->row(Key::PayPal);

        return [
            'stripe' => ['is_enabled' => $stripe->is_enabled, 'is_test_mode' => $stripe->exists ? $stripe->is_test_mode : true, 'publishable' => $p->publishableKey(), 'secret' => null],
            'paypal' => ['is_enabled' => $paypal->is_enabled, 'is_test_mode' => $paypal->exists ? $paypal->is_test_mode : true, 'client_id' => $p->paypalClientId(), 'secret' => null],
            'offline' => ['is_enabled' => $p->payAtCounter()],
        ];
    }

    /**
     * Saves all three; a bad key on one method does not stop the others. Errors go to the right field.
     *
     * @param  array<string, mixed>  $state
     */
    public static function save(array $state, string $prefix = 'data.', ?User $by = null): void
    {
        $errors = [];
        foreach (['stripe' => Key::Stripe, 'paypal' => Key::PayPal, 'offline' => Key::Offline] as $name => $key) {
            try {
                app(RestaurantPayments::class)->save($key, (array) ($state[$name] ?? []), $by);
            } catch (ValidationException $e) {
                foreach ($e->errors() as $field => $messages) {
                    $errors[$prefix.$name.'.'.$field] = $messages;
                }
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}
