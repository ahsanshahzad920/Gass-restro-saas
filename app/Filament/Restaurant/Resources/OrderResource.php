<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Actions\Orders\ChangeOrderStatus;
use App\Actions\Orders\TakePayment;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentStatus;
use App\Enums\ReasonType;
use App\Filament\Restaurant\Concerns\Money;
use App\Filament\Restaurant\Resources\OrderResource\ManageOrders;
use App\Filament\Restaurant\RestaurantResource;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\Reason;
use App\Support\Delivery\UberDirect;
use App\Support\Payments\PaymentException;
use App\Support\Payments\RestaurantPayments;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use UnitEnum;

class OrderResource extends RestaurantResource
{
    protected static ?string $model = Order::class;

    protected static string $permission = 'orders';

    protected static ?string $module = 'orders';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-receipt';

    protected static string|UnitEnum|null $navigationGroup = 'Today';

    protected static ?int $navigationSort = 50;

    public static function getModelLabel(): string
    {
        return __('order');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Orders');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    /** @return array<string, string> */
    public static function statusLabels(): array
    {
        return collect(OrderStatus::cases())->mapWithKeys(fn (OrderStatus $s) => [$s->value => __(ucfirst(str_replace('_', ' ', $s->value)))])->all();
    }

    /** @return array<int, string> */
    public static function reasons(ReasonType $type): array
    {
        return Reason::query()->where('type', $type)->where('is_active', true)->orderBy('sort')->get()->mapWithKeys(fn (Reason $r) => [$r->id => $r->label])->all();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('placed_at', 'desc')
            ->poll('15s')
            ->modifyQueryUsing(fn ($query) => $query->with(['branch', 'customer', 'payments']))
            ->searchDebounce('400ms')
            ->columns([
                TextColumn::make('daily_number')->label('#')->formatStateUsing(fn ($state): string => $state ? '#'.str_pad((string) $state, 2, '0', STR_PAD_LEFT) : '—')
                    ->description(fn (Order $r): ?string => $r->reference)->searchable(['reference']),
                // Search matches the customer's name/phone and the order's own saved name, alongside the
                // order number/code (reference) from the column above.
                TextColumn::make('customer_name')->label(__('Customer'))->state(fn (Order $r): string => $r->customer->name ?? $r->customer_name ?? ($r->table_name ? __('Table :name', ['name' => $r->table_name]) : '—'))
                    ->searchable(query: fn (\Illuminate\Database\Eloquent\Builder $query, string $search): \Illuminate\Database\Eloquent\Builder => $query->where(fn (\Illuminate\Database\Eloquent\Builder $q) => $q
                        ->where('customer_name', 'like', "%{$search}%")
                        ->orWhere('customer_phone', 'like', "%{$search}%")
                        ->orWhereHas('customer', fn (\Illuminate\Database\Eloquent\Builder $c) => $c->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%")))),
                TextColumn::make('type')->label(__('Type'))->badge()->color('gray')->formatStateUsing(fn (OrderType $state): string => __(ucfirst(str_replace('_', ' ', $state->value)))),
                TextColumn::make('is_test')->label(__('Test'))->badge()->color('warning')->formatStateUsing(fn ($state): string => $state ? __('Test') : ''),
                TextColumn::make('channel')->label(__('From'))->formatStateUsing(fn (OrderChannel $state): string => match ($state) {
                    OrderChannel::TableQr => __('Table QR'), OrderChannel::Pos => __('POS'), OrderChannel::Website => __('Website'), OrderChannel::Api => __('Delivery app'),
                })->toggleable(),
                TextColumn::make('status')->label(__('Status'))->badge()
                    ->formatStateUsing(fn (OrderStatus $state): string => static::statusLabels()[$state->value])
                    ->color(fn (OrderStatus $state): string => match ($state) {
                        OrderStatus::Completed => 'success', OrderStatus::Cancelled => 'danger', OrderStatus::Ready => 'info', OrderStatus::New, OrderStatus::AwaitingPayment => 'warning', default => 'gray',
                    }),
                // Computed payment state (single source of truth on the Order model), shown as an
                // icon + coloured badge consistent with the POS/KDS/Hub payment tags.
                TextColumn::make('payment_state')->label(__('Payment'))->badge()
                    ->state(fn (Order $r): string => $r->paymentState())
                    ->formatStateUsing(fn (string $state, Order $r): string => $r->paymentStateLabel())
                    ->icon(fn (string $state): string => match ($state) {
                        'paid' => 'lucide-check', 'part_paid' => 'lucide-coins', 'unpaid' => 'lucide-circle-alert', default => 'lucide-undo-2',
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'paid' => 'success', 'part_paid' => 'warning', 'unpaid' => 'danger', default => 'gray',
                    }),
                Money::column('total_minor', 'Total'),
                TextColumn::make('branch.name')->label(__('Branch'))->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('placed_at')->label(__('Placed'))->dateTime()->sortable(),
            ])
            ->filters([
                SelectFilter::make('branch_id')->label(__('Branch'))->relationship('branch', 'name'),
                SelectFilter::make('status')->label(__('Status'))->options(static::statusLabels())->multiple(),
                SelectFilter::make('type')->label(__('Type'))->options(collect(OrderType::cases())->mapWithKeys(fn ($t) => [$t->value => __(ucfirst(str_replace('_', ' ', $t->value)))])->all()),
                SelectFilter::make('payment_status')->label(__('Payment'))->options(collect(PaymentStatus::cases())->mapWithKeys(fn ($t) => [$t->value => __(ucfirst(str_replace('_', ' ', $t->value)))])->all()),
                Filter::make('business_date')->label(__('Business day'))->schema([
                    DatePicker::make('from')->label(__('From')), DatePicker::make('until')->label(__('Until')),
                ])->query(fn (Builder $query, array $data): Builder => $query
                    ->when($data['from'] ?? null, fn (Builder $q, $d) => $q->where('business_date', '>=', $d))
                    ->when($data['until'] ?? null, fn (Builder $q, $d) => $q->where('business_date', '<=', $d))),
            ])
            ->recordActions([
                Action::make('open')->label(__('Open'))->icon('lucide-eye')->modalSubmitAction(false)->slideOver()
                    ->modalHeading(fn (Order $r): string => __('Order :n', ['n' => $r->reference]))
                    ->modalContent(fn (Order $r): HtmlString => new HtmlString(view('filament.restaurant.order-detail', [
                        'order' => $r->load(['items.addons', 'taxes', 'payments.refunds', 'statusHistory.user', 'branch', 'customer']),
                    ])->render())),
                ActionGroup::make([
                    Action::make('advance')->label(__('Change status'))->icon('lucide-arrow-right-circle')
                        ->visible(fn (Order $r): bool => static::allowed('status') && $r->status->nextStatuses($r->type) !== [])
                        ->schema(fn (Order $r): array => [Select::make('status')->label(__('New status'))->required()->native()
                            ->options(collect($r->status->nextStatuses($r->type))->reject(fn ($s) => $s === OrderStatus::Cancelled)->mapWithKeys(fn ($s) => [$s->value => static::statusLabels()[$s->value]])->all())])
                        ->action(fn (Order $r, array $data) => app(ChangeOrderStatus::class)->handle($r, OrderStatus::from($data['status']), auth()->user())),
                    Action::make('pay')->label(__('Take payment'))->icon('lucide-banknote')
                        ->visible(fn (Order $r): bool => static::moduleOn('orders') && (auth()->user()?->can('payments.create') ?? false) && $r->status !== OrderStatus::Cancelled && $r->payment_status !== PaymentStatus::Paid)
                        ->schema(fn (Order $r): array => [
                            Select::make('method')->label(__('Method'))->required()->native()->default('card')
                                ->options(['cash' => __('Cash'), 'card' => __('Card (own terminal)'), 'online' => __('Online')]),
                            Money::field('amount', 'Amount')->required()->default($r->total_minor - app(TakePayment::class)->paid($r)),
                        ])
                        ->action(function (Order $r, array $data): void {
                            app(TakePayment::class)->pay($r, $data['method'], (int) $data['amount'], by: auth()->user());
                            Notification::make()->success()->title(__('Payment recorded'))->send();
                        }),
                    Action::make('refund')->label(__('Refund'))->icon('lucide-undo-2')->color('warning')
                        ->visible(fn (Order $r): bool => static::allowed('refund') && $r->payments()->where('status', PaymentStatus::Paid)->exists())
                        ->schema(fn (Order $r): array => [
                            Select::make('payment_id')->label(__('Payment'))->required()->native()
                                ->options($r->payments()->where('status', PaymentStatus::Paid)->get()->mapWithKeys(fn (OrderPayment $p) => [$p->id => __(ucfirst($p->method)).' · '.Money::format($p->amount_minor)])->all()),
                            Money::field('amount', 'Amount to refund')->required(),
                            Select::make('reason_id')->label(__('Reason'))->native()->required()->options(static::reasons(ReasonType::Refund)),
                        ])
                        ->action(function (Order $r, array $data): void {
                            $reason = Reason::query()->findOrFail($data['reason_id']);
                            // Online payments are refunded on the restaurant's own Stripe / PayPal account first.
                            try {
                                app(RestaurantPayments::class)->refund(OrderPayment::query()->where('order_id', $r->id)->findOrFail($data['payment_id']), (int) $data['amount'], (string) $reason->label, $reason->id, auth()->user());
                            } catch (PaymentException $e) {
                                Notification::make()->danger()->title($e->getMessage())->send();

                                return;
                            }
                            Notification::make()->success()->title(__('Refunded'))->send();
                        }),
                    Action::make('cancelDelivery')->label(__('Cancel Uber delivery'))->icon('lucide-bike')->color('danger')->requiresConfirmation()
                        ->visible(fn (Order $r): bool => static::allowed('cancel') && $r->delivery_provider_id !== null && ! in_array($r->delivery_status, ['delivered', 'canceled', 'returned'], true))
                        ->action(function (Order $r): void {
                            try {
                                app(UberDirect::class)->cancel($r, auth()->user());
                                Notification::make()->success()->title(__('Uber delivery cancelled'))->send();
                            } catch (PaymentException $e) {
                                Notification::make()->danger()->title($e->getMessage())->send();
                            }
                        }),
                    Action::make('cancel')->label(__('Cancel order'))->icon('lucide-x-circle')->color('danger')
                        ->visible(fn (Order $r): bool => static::allowed('cancel') && $r->status->canBecome(OrderStatus::Cancelled, $r->type))
                        ->schema([
                            Select::make('reason_id')->label(__('Reason'))->native()->required()->options(fn (): array => static::reasons(ReasonType::Cancel)),
                            Textarea::make('note')->label(__('Note'))->rows(2)->maxLength(200),
                        ])
                        ->action(function (Order $r, array $data): void {
                            $reason = Reason::query()->findOrFail($data['reason_id']);
                            app(ChangeOrderStatus::class)->handle($r, OrderStatus::Cancelled, auth()->user(), trim($reason->label.'. '.($data['note'] ?? ''), '. '));
                            Notification::make()->success()->title(__('Order cancelled'))->send();
                        }),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageOrders::route('/')];
    }
}
