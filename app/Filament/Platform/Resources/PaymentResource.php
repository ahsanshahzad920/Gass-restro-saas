<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources;

use App\Billing\BillingException;
use App\Billing\Gateways;
use App\Billing\Gateways\StripeGateway;
use App\Billing\InvoicePdf;
use App\Billing\SubscriptionService;
use App\Enums\PaymentGateway as GatewayKey;
use App\Enums\PaymentStatus;
use App\Filament\Platform\PlatformResource;
use App\Models\Invoice;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\WebhookEvent;
use App\Support\Money\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\GlobalSearch\GlobalSearchResult;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\HtmlString;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;
use ZipArchive;

/** Subscription payments and their invoices: preview, download, resend, details, refunds, retries and exports. */
class PaymentResource extends PlatformResource
{
    protected static ?string $model = SubscriptionPayment::class;

    protected static string $permissionModule = 'payments';

    protected static array $permissionAbilities = ['view_any'];

    protected static string|BackedEnum|null $navigationIcon = 'lucide-receipt';

    protected static string|UnitEnum|null $navigationGroup = 'Billing';

    protected static ?int $navigationSort = 30;

    protected static ?string $slug = 'payments';

    protected static ?string $recordTitleAttribute = 'gateway_reference';

    /** @return list<string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['gateway_reference'];
    }

    /**
     * Invoices are tenant-owned, so the search runs on them directly (unscoped) instead of through a whereHas.
     *
     * @return \Illuminate\Support\Collection<int, GlobalSearchResult>
     */
    public static function getGlobalSearchResults(string $search): \Illuminate\Support\Collection
    {
        $invoiceIds = Invoice::withoutTenancy()->where('number', 'like', '%'.$search.'%')->limit(10)->pluck('id');

        return static::getEloquentQuery()->where(fn (Builder $q) => $q->whereIn('invoice_id', $invoiceIds)->orWhere('gateway_reference', 'like', '%'.$search.'%'))
            ->limit(10)->get()
            ->map(fn (SubscriptionPayment $p): GlobalSearchResult => new GlobalSearchResult(static::getGlobalSearchResultTitle($p), static::getGlobalSearchResultUrl($p), static::getGlobalSearchResultDetails($p)));
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        /** @var SubscriptionPayment $record */
        return ($record->invoice->number ?? $record->gateway_reference ?? '?').' · '.($record->subscription?->tenant?->label() ?? '');
    }

    public static function getGlobalSearchResultDetails(Model $record): array
    {
        /** @var SubscriptionPayment $record */
        return [__('Invoice') => (string) $record->invoice?->number, __('Amount') => (new Money($record->amount_minor, $record->currency_code))->format()];
    }

    public static function getGlobalSearchResultUrl(Model $record): string
    {
        /** @var SubscriptionPayment $record */
        return url('admin/payments').'?'.http_build_query(['tableSearch' => $record->invoice->number ?? $record->gateway_reference]);
    }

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
        return SubscriptionPayment::withoutTenancy()->with(['subscription' => fn ($q) => $q->withoutGlobalScopes(), 'subscription.tenant', 'subscription.plan', 'invoice' => fn ($q) => $q->withoutGlobalScopes()]);
    }

    public static function isDemo(SubscriptionPayment $p): bool
    {
        return str_starts_with((string) $p->gateway_reference, 'demo_');
    }

    private static function money(int $minor, string $currency): string
    {
        return (new Money($minor, $currency))->format();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('paid_at', 'desc')
            ->columns([
                TextColumn::make('paid_at')->label(__('Date'))->dateTime()->sortable()->placeholder(fn (SubscriptionPayment $record): string => (string) $record->created_at?->toDayDateTimeString()),
                TextColumn::make('subscription.tenant.name')->label(__('Restaurant'))->searchable()
                    ->description(fn (SubscriptionPayment $record): string => (string) $record->subscription?->tenant?->slug.' · '.$record->subscription?->plan?->name),
                TextColumn::make('amount_minor')->label(__('Amount'))->sortable()->alignEnd()
                    ->formatStateUsing(fn (SubscriptionPayment $record): string => self::money($record->amount_minor, $record->currency_code))
                    ->description(fn (SubscriptionPayment $record): ?string => $record->refunded_minor > 0 ? __('Refunded :amount', ['amount' => self::money($record->refunded_minor, $record->currency_code)]) : null),
                TextColumn::make('status')->label(__('Status'))->badge()
                    ->formatStateUsing(fn (SubscriptionPayment $record): string => __(str_replace('_', ' ', ucfirst($record->status->value))))
                    ->color(fn (SubscriptionPayment $record): string => match ($record->status) {
                        PaymentStatus::Paid => 'success', PaymentStatus::Failed => 'danger', PaymentStatus::Refunded, PaymentStatus::PartiallyRefunded => 'warning', default => 'gray',
                    }),
                TextColumn::make('gateway')->label(__('Gateway'))->formatStateUsing(fn (SubscriptionPayment $record): string => $record->gateway->name.(self::isDemo($record) ? ' · '.__('demo') : '')),
                TextColumn::make('invoice.number')->label(__('Invoice'))->searchable(),
                TextColumn::make('gateway_reference')->label(__('Reference'))->toggleable(isToggledHiddenByDefault: true)->copyable(),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('Status'))->options(collect(PaymentStatus::cases())->mapWithKeys(fn (PaymentStatus $s): array => [$s->value => __(str_replace('_', ' ', ucfirst($s->value)))])->all()),
                SelectFilter::make('currency_code')->label(__('Currency'))->options(['USD' => 'USD', 'AUD' => 'AUD']),
                SelectFilter::make('gateway')->label(__('Gateway'))->options(['stripe' => 'Stripe', 'paypal' => 'PayPal', 'offline' => __('Manual')]),
                Filter::make('dates')->schema([DatePicker::make('from')->label(__('From')), DatePicker::make('until')->label(__('Until'))])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $d) => $q->whereDate('paid_at', '>=', $d))
                        ->when($data['until'] ?? null, fn (Builder $q, $d) => $q->whereDate('paid_at', '<=', $d))),
            ])
            ->headerActions([
                Action::make('csv')->label(__('Export CSV'))->icon('lucide-download')->color('gray')
                    ->authorize(fn (): bool => self::allowed('reports.export'))
                    ->action(fn ($livewire): StreamedResponse => self::csv($livewire->getFilteredSortedTableQuery()?->limit(20000)->get() ?? new Collection)),
            ])
            ->recordActions([
                ActionGroup::make([
                    Action::make('preview')->label(__('View invoice'))->icon('lucide-eye')
                        ->visible(fn (SubscriptionPayment $record): bool => $record->invoice !== null)
                        ->modalContent(fn (SubscriptionPayment $record): HtmlString => new HtmlString('<iframe title="'.e(__('Invoice')).'" src="'.e(URL::signedRoute('billing.invoice', [$record->invoice->ulid, 'inline' => 1])).'" class="h-[70vh] w-full rounded-lg border"></iframe>'))
                        ->modalWidth('5xl')->modalSubmitAction(false)->modalCancelActionLabel(__('Close')),
                    Action::make('pdf')->label(__('Download PDF'))->icon('lucide-file-down')
                        ->visible(fn (SubscriptionPayment $record): bool => $record->invoice !== null)
                        ->url(fn (SubscriptionPayment $record): string => URL::signedRoute('billing.invoice', $record->invoice->ulid), shouldOpenInNewTab: true),
                    Action::make('details')->label(__('Payment details'))->icon('lucide-info')
                        ->slideOver()->modalSubmitAction(false)->modalCancelActionLabel(__('Close'))
                        ->modalContent(fn (SubscriptionPayment $record): HtmlString => self::details($record)),
                    Action::make('resend')->label(__('Resend invoice email'))->icon('lucide-send')
                        ->authorize(fn (): bool => self::allowed('invoices.resend'))
                        ->visible(fn (SubscriptionPayment $record): bool => $record->invoice !== null && $record->status !== PaymentStatus::Failed)
                        ->requiresConfirmation()->modalDescription(__('Emails the receipt with the invoice link to the restaurant owner again.'))
                        ->action(function (SubscriptionPayment $record): void {
                            app(SubscriptionService::class)->notify($record->subscription, 'receipt', [
                                'amount' => self::money($record->amount_minor, $record->currency_code), 'number' => $record->invoice->number,
                                'next' => $record->subscription->current_period_ends_at?->toFormattedDateString() ?? '-', 'invoice_url' => URL::signedRoute('billing.invoice', $record->invoice->ulid),
                            ]);
                            activity('billing')->causedBy(auth()->user())->performedOn($record)->event('invoice.resent')->log('Resent invoice '.$record->invoice->number);
                            Notification::make()->title(__('Invoice email sent.'))->success()->send();
                        }),
                    Action::make('retry')->label(__('Retry payment'))->icon('lucide-rotate-ccw')
                        ->authorize(fn (): bool => self::allowed('payments.retry'))
                        ->visible(fn (SubscriptionPayment $record): bool => $record->status === PaymentStatus::Failed && $record->gateway === GatewayKey::Stripe && ! self::isDemo($record))
                        ->requiresConfirmation()->modalDescription(__('Stripe charges the open invoice of this subscription again with the saved card.'))
                        ->action(function (SubscriptionPayment $record): void {
                            try {
                                $gateway = app(Gateways::class)->get(GatewayKey::Stripe);
                                if ($gateway instanceof StripeGateway) {
                                    $gateway->retryLatestInvoice($record->subscription);
                                }
                                activity('billing')->causedBy(auth()->user())->performedOn($record)->event('payment.retried')->log('Retried a failed payment');
                                Notification::make()->title(__('Retry sent to Stripe. The result arrives by webhook.'))->success()->send();
                            } catch (BillingException $e) {
                                Notification::make()->title($e->getMessage())->danger()->send();
                            }
                        }),
                    Action::make('refund')->label(__('Refund'))->icon('lucide-undo-2')->color('danger')
                        ->authorize(fn (): bool => self::allowed('payments.refund'))
                        ->visible(fn (SubscriptionPayment $record): bool => in_array($record->status, [PaymentStatus::Paid, PaymentStatus::PartiallyRefunded], true) && $record->refunded_minor < $record->amount_minor)
                        ->disabled(fn (SubscriptionPayment $record): bool => self::isDemo($record))
                        ->tooltip(fn (SubscriptionPayment $record): ?string => self::isDemo($record) ? __('Demo payment — no gateway record') : null)
                        ->schema(fn (SubscriptionPayment $record): array => [
                            TextInput::make('amount')->label(__('Amount (:currency)', ['currency' => $record->currency_code]))->required()->numeric()->minValue(0.01)
                                ->default((new Money($record->amount_minor - $record->refunded_minor, $record->currency_code))->toDecimal())
                                ->helperText(__('Up to :max. A smaller amount is a partial refund.', ['max' => self::money($record->amount_minor - $record->refunded_minor, $record->currency_code)])),
                        ])
                        ->requiresConfirmation()->modalDescription(__('The money goes back to the card or PayPal account. This cannot be undone.'))
                        ->action(function (SubscriptionPayment $record, array $data): void {
                            abort_if(self::isDemo($record), 422, __('Demo payment — no gateway record'));
                            try {
                                app(SubscriptionService::class)->refund($record, Money::fromDecimal((string) $data['amount'], $record->currency_code)->minor, auth()->user());
                                Notification::make()->title(__('Refunded.'))->success()->send();
                            } catch (BillingException $e) {
                                Notification::make()->title($e->getMessage())->danger()->send();
                            }
                        }),
                ]),
            ])
            ->toolbarActions([
                BulkAction::make('zip')->label(__('Download PDFs (zip)'))->icon('lucide-file-archive')
                    ->action(fn (Collection $records): BinaryFileResponse => self::zip($records)),
                BulkAction::make('csvSelected')->label(__('Export CSV'))->icon('lucide-download')
                    ->authorize(fn (): bool => self::allowed('reports.export'))
                    ->action(fn (Collection $records): StreamedResponse => self::csv($records)),
            ])
            ->emptyStateHeading(__('No payments yet'))
            ->emptyStateDescription(__('Payments appear here when restaurants pay by card, PayPal or bank transfer.'));
    }

    private static function details(SubscriptionPayment $p): HtmlString
    {
        $hook = WebhookEvent::query()->where('gateway', $p->gateway)->where('payload', 'like', '%'.$p->gateway_reference.'%')->latest('id')->first();
        $rows = [
            __('Restaurant') => $p->subscription?->tenant?->name, __('Plan') => $p->subscription?->plan?->name,
            __('Amount') => self::money($p->amount_minor, $p->currency_code), __('Refunded') => self::money($p->refunded_minor, $p->currency_code),
            __('Status') => $p->status->value, __('Gateway') => $p->gateway->name, __('Gateway reference') => $p->gateway_reference,
            __('Gateway subscription') => $p->subscription?->gateway_subscription_id, __('Gateway customer') => $p->subscription?->gateway_customer_id,
            __('Card / PayPal account') => __('Kept by the gateway (open it there)'), __('Gateway fee') => __('Not reported by the gateway'),
            __('Failure reason') => $p->failure_reason, __('Bank reference') => $p->offline_reference,
            __('Paid at') => $p->paid_at?->toDayDateTimeString(), __('Invoice') => $p->invoice?->number,
        ];
        $html = '<dl class="grid gap-2 text-sm">';
        foreach ($rows as $k => $v) {
            $html .= '<div class="flex justify-between gap-4 border-b pb-1"><dt class="text-gray-500">'.e($k).'</dt><dd class="break-all text-end font-medium">'.e((string) ($v ?? '—')).'</dd></div>';
        }
        if ($hook !== null) {
            $html .= '<p class="pt-2"><a class="font-semibold text-primary-600 underline" href="'.e(url('admin/webhooks').'?'.http_build_query(['tableSearch' => $hook->event_id])).'">'.e(__('Raw webhook event :id', ['id' => $hook->event_id])).'</a></p>';
        }

        return new HtmlString($html.'</dl>');
    }

    /** @param Collection<int, covariant \Illuminate\Database\Eloquent\Model> $rows */
    private static function csv(Collection $rows): StreamedResponse
    {
        activity('billing')->causedBy(auth()->user())->event('payments.exported')->withProperties(['rows' => $rows->count()])->log('Exported payments CSV');

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['paid_at', 'restaurant', 'plan', 'invoice', 'gateway', 'reference', 'currency', 'amount', 'refunded', 'net', 'status']);
            foreach ($rows as $p) {
                if (! $p instanceof SubscriptionPayment) {
                    continue;
                }
                fputcsv($out, [$p->paid_at?->toDateTimeString(), $p->subscription?->tenant?->name, $p->subscription?->plan?->name, $p->invoice?->number, $p->gateway->value, $p->gateway_reference, $p->currency_code,
                    (new Money($p->amount_minor, $p->currency_code))->toDecimal(), (new Money($p->refunded_minor, $p->currency_code))->toDecimal(), (new Money($p->amount_minor - $p->refunded_minor, $p->currency_code))->toDecimal(), $p->status->value]);
            }
            fclose($out);
        }, 'payments-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv']);
    }

    /** @param Collection<int, covariant \Illuminate\Database\Eloquent\Model> $rows */
    private static function zip(Collection $rows): BinaryFileResponse
    {
        $path = storage_path('app/private/invoices-'.now()->format('Ymd-His').'-'.auth()->id().'.zip');
        @mkdir(dirname($path), 0775, true);
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $pdf = app(InvoicePdf::class);
        foreach ($rows->take(200) as $p) {
            if ($p instanceof SubscriptionPayment && $p->invoice !== null) {
                $zip->addFromString($p->invoice->number.'.pdf', $p->subscription->tenant->run(fn (): string => $pdf->bytes($p->invoice)));
            }
        }
        $zip->close();
        activity('billing')->causedBy(auth()->user())->event('invoices.zipped')->withProperties(['count' => $rows->count()])->log('Downloaded invoice PDFs');

        return response()->download($path)->deleteFileAfterSend();
    }

    public static function getPages(): array
    {
        return ['index' => PaymentResource\ManagePayments::route('/')];
    }
}
