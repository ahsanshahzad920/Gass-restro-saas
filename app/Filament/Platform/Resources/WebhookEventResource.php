<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources;

use App\Enums\WebhookStatus;
use App\Filament\Platform\PlatformResource;
use App\Jobs\ProcessBillingWebhook;
use App\Models\WebhookEvent;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\HtmlString;
use UnitEnum;

/** Every Stripe/PayPal event we received: status, timing, error, payload; reprocess or mark ignored. */
class WebhookEventResource extends PlatformResource
{
    protected static ?string $model = WebhookEvent::class;

    protected static string $permissionModule = 'webhooks';

    protected static array $permissionAbilities = ['view_any'];

    protected static string|BackedEnum|null $navigationIcon = 'lucide-webhook';

    protected static string|UnitEnum|null $navigationGroup = 'Billing';

    protected static ?int $navigationSort = 45;

    protected static ?string $slug = 'webhooks';

    public static function getModelLabel(): string
    {
        return __('webhook event');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Webhook events');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    private static function reprocess(WebhookEvent $event): void
    {
        $event->forceFill(['status' => WebhookStatus::Received, 'error' => null])->save();
        ProcessBillingWebhook::dispatch($event->id);
        activity('billing')->causedBy(auth()->user())->performedOn($event)->event('webhook.reprocessed')->log('Reprocessed webhook '.$event->event_type.' '.$event->event_id);
    }

    private static function ignore(WebhookEvent $event): void
    {
        $event->forceFill(['status' => WebhookStatus::Ignored, 'processed_at' => now()])->save();
        activity('billing')->causedBy(auth()->user())->performedOn($event)->event('webhook.ignored')->log('Marked webhook ignored '.$event->event_type.' '.$event->event_id);
    }

    public static function table(Table $table): Table
    {
        $can = fn (): bool => self::allowed('webhooks.reprocess');

        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label(__('Received'))->dateTime()->sortable(),
                TextColumn::make('gateway')->label(__('Gateway'))->formatStateUsing(fn (WebhookEvent $record): string => $record->gateway->name),
                TextColumn::make('event_type')->label(__('Event'))->searchable()->description(fn (WebhookEvent $record): string => $record->event_id),
                TextColumn::make('event_id')->searchable()->hidden(),
                TextColumn::make('status')->label(__('Status'))->badge()
                    ->formatStateUsing(fn (WebhookEvent $record): string => __(ucfirst($record->status->value)))
                    ->color(fn (WebhookEvent $record): string => match ($record->status) {
                        WebhookStatus::Processed => 'success', WebhookStatus::Failed => 'danger', WebhookStatus::Ignored => 'gray', default => 'warning'
                    }),
                TextColumn::make('processing_ms')->label(__('Time'))->formatStateUsing(fn ($state): string => $state === null ? '—' : $state.' ms')->sortable(),
                TextColumn::make('attempts')->label(__('Tries'))->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('error')->label(__('Error'))->limit(60)->placeholder('—')->wrap()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('gateway')->label(__('Gateway'))->options(['stripe' => 'Stripe', 'paypal' => 'PayPal']),
                SelectFilter::make('status')->label(__('Status'))->options(collect(WebhookStatus::cases())->mapWithKeys(fn (WebhookStatus $s): array => [$s->value => __(ucfirst($s->value))])->all()),
                SelectFilter::make('event_type')->label(__('Event'))->searchable()
                    ->options(fn (): array => WebhookEvent::query()->distinct()->orderBy('event_type')->limit(200)->pluck('event_type', 'event_type')->all()),
                Filter::make('dates')->schema([DatePicker::make('from')->label(__('From')), DatePicker::make('until')->label(__('Until'))])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $d) => $q->whereDate('created_at', '>=', $d))
                        ->when($data['until'] ?? null, fn (Builder $q, $d) => $q->whereDate('created_at', '<=', $d))),
            ])
            ->recordActions([
                Action::make('payload')->label(__('Details'))->icon('lucide-braces')->slideOver()->modalWidth('3xl')
                    ->modalSubmitAction(false)->modalCancelActionLabel(__('Close'))
                    ->modalContent(fn (WebhookEvent $record): HtmlString => new HtmlString(
                        ($record->error ? '<p class="mb-3 rounded-lg bg-danger-50 p-3 text-sm text-danger-800">'.e($record->error).'</p>' : '')
                        .'<pre class="max-h-[70vh] overflow-auto rounded-lg bg-gray-950 p-4 text-xs text-gray-100">'.e((string) json_encode($record->payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)).'</pre>')),
                Action::make('reprocess')->label(__('Reprocess'))->icon('lucide-rotate-ccw')->authorize($can)
                    ->requiresConfirmation()->modalDescription(__('Runs this event again on the queue. Payments are never recorded twice.'))
                    ->action(function (WebhookEvent $record): void {
                        self::reprocess($record);
                        Notification::make()->title(__('Queued again.'))->success()->send();
                    }),
                Action::make('ignore')->label(__('Mark ignored'))->icon('lucide-eye-off')->color('gray')->authorize($can)
                    ->visible(fn (WebhookEvent $record): bool => $record->status !== WebhookStatus::Ignored)
                    ->requiresConfirmation()
                    ->action(fn (WebhookEvent $record) => self::ignore($record)),
            ])
            ->toolbarActions([
                BulkAction::make('bulkReprocess')->label(__('Reprocess'))->icon('lucide-rotate-ccw')->authorize($can)->requiresConfirmation()
                    ->action(function (Collection $records): void {
                        $records->each(fn ($r) => $r instanceof WebhookEvent ? self::reprocess($r) : null);
                        Notification::make()->title(__(':n events queued again.', ['n' => $records->count()]))->success()->send();
                    }),
                BulkAction::make('bulkIgnore')->label(__('Mark ignored'))->icon('lucide-eye-off')->authorize($can)->requiresConfirmation()
                    ->action(fn (Collection $records) => $records->each(fn ($r) => $r instanceof WebhookEvent ? self::ignore($r) : null)),
            ])
            ->emptyStateHeading(__('No webhook events yet'))
            ->emptyStateDescription(__('Stripe and PayPal events appear here once the webhook URLs from Payment gateways are set at the provider.'));
    }

    public static function getPages(): array
    {
        return ['index' => WebhookEventResource\ManageWebhookEvents::route('/')];
    }
}
