<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources;

use App\Filament\Platform\PlatformResource;
use App\Models\SentEmail;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\HtmlString;
use UnitEnum;

/** A copy of every email the platform sent; view and resend. Opens are not tracked. */
class SentEmailResource extends PlatformResource
{
    protected static ?string $model = SentEmail::class;

    protected static string $permissionModule = 'sent_emails';

    protected static array $permissionAbilities = ['view_any'];

    protected static string|BackedEnum|null $navigationIcon = 'lucide-mail-check';

    protected static string|UnitEnum|null $navigationGroup = 'Communication';

    protected static ?int $navigationSort = 30;

    protected static ?string $slug = 'sent-emails';

    public static function getModelLabel(): string
    {
        return __('sent email');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Sent emails');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('tenant'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label(__('Sent'))->dateTime()->sortable(),
                TextColumn::make('to')->label(__('To'))->searchable()->limit(32),
                TextColumn::make('subject')->label(__('Subject'))->searchable()->limit(45)->wrap()->description(fn (SentEmail $record): ?string => $record->template),
                TextColumn::make('tenant.name')->label(__('Restaurant'))->placeholder('—')->toggleable()->description(fn (SentEmail $record): ?string => $record->tenant?->slug),
                TextColumn::make('status')->label(__('Status'))->badge()->color('success')->tooltip(__('Opens are not tracked')),
            ])
            ->filters([
                SelectFilter::make('template')->label(__('Template'))->options(fn (): array => SentEmail::query()->whereNotNull('template')->distinct()->pluck('template', 'template')->all()),
                Filter::make('dates')->schema([DatePicker::make('from')->label(__('From')), DatePicker::make('until')->label(__('Until'))])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $d) => $q->whereDate('created_at', '>=', $d))
                        ->when($data['until'] ?? null, fn (Builder $q, $d) => $q->whereDate('created_at', '<=', $d))),
            ])
            ->recordActions([
                Action::make('view')->label(__('View'))->icon('lucide-eye')->modalWidth('4xl')->modalSubmitAction(false)->modalCancelActionLabel(__('Close'))
                    ->modalContent(fn (SentEmail $record): HtmlString => new HtmlString('<iframe title="'.e($record->subject).'" sandbox srcdoc="'.e((string) $record->html).'" class="h-[65vh] w-full rounded-lg border bg-white"></iframe>')),
                Action::make('resend')->label(__('Resend'))->icon('lucide-send')
                    ->authorize(fn (): bool => self::allowed('emails.send_test'))
                    ->requiresConfirmation()->modalDescription(fn (SentEmail $record): string => __('Sends the same email to :to again.', ['to' => $record->to]))
                    ->action(function (SentEmail $record): void {
                        Mail::html((string) $record->html, fn ($m) => $m->to(array_map('trim', explode(',', $record->to)))->subject($record->subject));
                        activity('platform')->causedBy(auth()->user())->performedOn($record)->event('email.resent')->log('Resent "'.$record->subject.'" to '.$record->to);
                        Notification::make()->title(__('Sent again.'))->success()->send();
                    }),
            ])
            ->emptyStateHeading(__('No emails sent yet'))
            ->emptyStateDescription(__('Every email the platform sends is listed here, with its text.'));
    }

    public static function getPages(): array
    {
        return ['index' => SentEmailResource\ManageSentEmails::route('/')];
    }
}
