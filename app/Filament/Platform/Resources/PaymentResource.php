<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources;

use App\Billing\BillingException;
use App\Billing\SubscriptionService;
use App\Enums\PaymentStatus;
use App\Filament\Platform\PlatformResource;
use App\Models\SubscriptionPayment;
use App\Support\Money\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\URL;
use UnitEnum;

/** Subscription payments with their invoices; full or partial refunds through the gateway. */
class PaymentResource extends PlatformResource
{
    protected static ?string $model = SubscriptionPayment::class;

    protected static string $permissionModule = 'payments';

    protected static array $permissionAbilities = ['view_any'];

    protected static string|BackedEnum|null $navigationIcon = 'lucide-receipt';

    protected static string|UnitEnum|null $navigationGroup = 'Billing';

    protected static ?int $navigationSort = 30;

    protected static ?string $slug = 'payments';

    public static function getModelLabel(): string
    {
        return __('payment');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Payments & invoices');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    /** @return Builder<SubscriptionPayment> */
    public static function getEloquentQuery(): Builder
    {
        return SubscriptionPayment::withoutTenancy()->with(['subscription' => fn ($query) => $query->withoutGlobalScopes(), 'subscription.tenant', 'subscription.plan', 'invoice' => fn ($query) => $query->withoutGlobalScopes()]);
    }

    public static function table(Table $table): Table
    {
        $money = fn (int $minor, string $currency): string => (new Money($minor, $currency))->format();

        return $table
            ->defaultSort('paid_at', 'desc')
            ->columns([
                TextColumn::make('paid_at')->label(__('Paid'))->dateTime()->sortable(),
                TextColumn::make('subscription.tenant.name')->label(__('Restaurant'))->searchable(),
                TextColumn::make('subscription.plan.name')->label(__('Plan')),
                TextColumn::make('amount_minor')->label(__('Amount'))->sortable()
                    ->formatStateUsing(fn (SubscriptionPayment $record): string => $money($record->amount_minor, $record->currency_code))
                    ->description(fn (SubscriptionPayment $record): ?string => $record->refunded_minor > 0 ? __('Refunded :amount', ['amount' => $money($record->refunded_minor, $record->currency_code)]) : null),
                TextColumn::make('status')->label(__('Status'))->badge()
                    ->formatStateUsing(fn (SubscriptionPayment $record): string => __(str_replace('_', ' ', ucfirst($record->status->value))))
                    ->color(fn (SubscriptionPayment $record): string => match ($record->status) {
                        PaymentStatus::Paid => 'success',
                        PaymentStatus::Failed => 'danger',
                        PaymentStatus::Refunded, PaymentStatus::PartiallyRefunded => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('gateway')->label(__('Gateway'))->formatStateUsing(fn (SubscriptionPayment $record): string => $record->gateway->name),
                TextColumn::make('invoice.number')->label(__('Invoice'))->searchable()
                    ->url(fn (SubscriptionPayment $record): ?string => $record->invoice ? URL::signedRoute('billing.invoice', $record->invoice->ulid) : null, shouldOpenInNewTab: true),
                TextColumn::make('gateway_reference')->label(__('Reference'))->toggleable(isToggledHiddenByDefault: true)->copyable(),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('Status'))->options(collect(PaymentStatus::cases())->mapWithKeys(fn (PaymentStatus $s): array => [$s->value => __(str_replace('_', ' ', ucfirst($s->value)))])->all()),
                SelectFilter::make('currency_code')->label(__('Currency'))->options(['USD' => 'USD', 'AUD' => 'AUD']),
                SelectFilter::make('gateway')->label(__('Gateway'))->options(['stripe' => 'Stripe', 'paypal' => 'PayPal', 'offline' => __('Offline')]),
                Filter::make('this_month')->label(__('This month'))->query(fn (Builder $query) => $query->where('paid_at', '>=', now()->startOfMonth())),
            ])
            ->recordActions([
                Action::make('refund')->label(__('Refund'))->icon('lucide-undo-2')->color('danger')
                    ->authorize(fn (): bool => self::allowed('payments.refund'))->visible(fn (SubscriptionPayment $record): bool => in_array($record->status, [PaymentStatus::Paid, PaymentStatus::PartiallyRefunded], true) && $record->refunded_minor < $record->amount_minor)
                    ->schema(fn (SubscriptionPayment $record): array => [
                        TextInput::make('amount')->label(__('Amount (:currency)', ['currency' => $record->currency_code]))->required()->numeric()->minValue(0.01)
                            ->default((new Money($record->amount_minor - $record->refunded_minor, $record->currency_code))->toDecimal())
                            ->helperText(__('Up to :max. A smaller amount is a partial refund.', ['max' => $money($record->amount_minor - $record->refunded_minor, $record->currency_code)])),
                    ])
                    ->requiresConfirmation()
                    ->action(function (SubscriptionPayment $record, array $data): void {
                        try {
                            app(SubscriptionService::class)->refund($record, Money::fromDecimal((string) $data['amount'], $record->currency_code)->minor, auth()->user());
                            Notification::make()->title(__('Refunded.'))->success()->send();
                        } catch (BillingException $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => PaymentResource\ManagePayments::route('/')];
    }
}
