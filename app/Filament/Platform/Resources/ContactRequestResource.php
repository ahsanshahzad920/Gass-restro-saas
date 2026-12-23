<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources;

use App\Filament\Platform\PlatformResource;
use App\Models\ContactRequest;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Mail;
use UnitEnum;

/** Contact and demo requests from the landing page: status, owner, notes, reply by email, convert to a restaurant. */
class ContactRequestResource extends PlatformResource
{
    protected static ?string $model = ContactRequest::class;

    protected static string $permissionModule = 'contact_requests';

    protected static array $permissionAbilities = ['view_any', 'update'];

    protected static string|BackedEnum|null $navigationIcon = 'lucide-inbox';

    protected static string|UnitEnum|null $navigationGroup = 'Communication';

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'contact-requests';

    public const array STATUSES = ['new' => 'New', 'contacted' => 'Contacted', 'converted' => 'Converted', 'spam' => 'Spam'];

    public static function getModelLabel(): string
    {
        return __('request');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Contact & demo requests');
    }

    /** Short label for the (narrow) sidebar panel; the page keeps the full plural label. */
    public static function getNavigationLabel(): string
    {
        return __('Contact requests');
    }

    /** @return array<int, string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'email', 'restaurant'];
    }

    public static function getGlobalSearchResultTitle(\Illuminate\Database\Eloquent\Model $record): string
    {
        return $record->name.($record->restaurant ? ' · '.$record->restaurant : '');
    }

    /** @return array<string, string> */
    public static function getGlobalSearchResultDetails(\Illuminate\Database\Eloquent\Model $record): array
    {
        return [__('Email') => (string) $record->email, __('Type') => $record->type === 'demo' ? __('Demo') : __('Contact')];
    }

    public static function getGlobalSearchResultUrl(\Illuminate\Database\Eloquent\Model $record): string
    {
        return static::getUrl('index');
    }

    public static function getNavigationBadge(): ?string
    {
        $n = ContactRequest::query()->where('status', 'new')->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('status')->label(__('Status'))->options(array_map('__', self::STATUSES))->required(),
            Select::make('assigned_to_id')->label(__('Assigned to'))->searchable()
                ->options(fn (): array => User::query()->whereHas('platformRoles')->orderBy('name')->pluck('name', 'id')->all()),
            Textarea::make('notes')->label(__('Internal notes'))->rows(4)->maxLength(5000)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('assignedTo'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label(__('Received'))->since()->sortable(),
                TextColumn::make('name')->label(__('From'))->searchable(['name', 'email', 'restaurant'])->description(fn (ContactRequest $record): string => $record->email.($record->phone ? ' · '.$record->phone : '')),
                TextColumn::make('type')->label(__('Type'))->badge()->formatStateUsing(fn (string $state): string => $state === 'demo' ? __('Demo') : __('Contact')),
                TextColumn::make('restaurant')->label(__('Restaurant'))->placeholder('—')->description(fn (ContactRequest $record): ?string => $record->country_code),
                TextColumn::make('message')->label(__('Message'))->limit(60)->wrap()->toggleable(),
                TextColumn::make('status')->label(__('Status'))->badge()->formatStateUsing(fn (string $state): string => __(self::STATUSES[$state] ?? $state))
                    ->color(fn (string $state): string => match ($state) {
                        'new' => 'warning', 'converted' => 'success', 'spam' => 'gray', default => 'info'
                    }),
                TextColumn::make('assignedTo.name')->label(__('Assigned'))->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('Status'))->options(array_map('__', self::STATUSES)),
                SelectFilter::make('type')->label(__('Type'))->options(['contact' => __('Contact'), 'demo' => __('Demo')]),
            ])
            ->recordActions([
                ActionGroup::make([
                    EditAction::make()->label(__('Status, owner & notes')),
                    Action::make('reply')->label(__('Reply by email'))->icon('lucide-reply')
                        ->authorize(fn (): bool => self::allowed('contact_requests.update'))
                        ->schema(fn (ContactRequest $record): array => [
                            TextInput::make('subject')->label(__('Subject'))->required()->default(__('Re: your message to :app', ['app' => config('app.name')])),
                            Textarea::make('body')->label(__('Message'))->required()->rows(8)->default(__("Hi :name,\n\n", ['name' => $record->name])),
                        ])
                        ->action(function (ContactRequest $record, array $data): void {
                            Mail::raw($data['body'], fn ($m) => $m->to($record->email, $record->name)->subject($data['subject'])->replyTo((string) auth()->user()?->email, (string) auth()->user()?->name));
                            $record->forceFill(['status' => $record->status === 'new' ? 'contacted' : $record->status, 'notes' => trim($record->notes."\n\n".now()->toDayDateTimeString().' '.auth()->user()?->name.' replied: '.$data['subject'])])->save();
                            activity('platform')->causedBy(auth()->user())->performedOn($record)->event('contact.replied')->log('Replied to '.$record->email);
                            Notification::make()->title(__('Reply sent.'))->success()->send();
                        }),
                    Action::make('convert')->label(__('Convert to restaurant'))->icon('lucide-store')
                        ->authorize(fn (): bool => self::allowed('tenants.create'))
                        ->visible(fn (ContactRequest $record): bool => $record->status !== 'converted')
                        ->action(function (ContactRequest $record) {
                            $record->forceFill(['status' => 'converted'])->save();

                            return redirect(TenantResource::getUrl('create').'?'.http_build_query(['name' => $record->name, 'email' => $record->email, 'restaurant' => $record->restaurant]));
                        }),
                    Action::make('spam')->label(__('Mark as spam'))->icon('lucide-ban')->color('gray')
                        ->authorize(fn (): bool => self::allowed('contact_requests.update'))
                        ->visible(fn (ContactRequest $record): bool => $record->status !== 'spam')
                        ->action(fn (ContactRequest $record) => $record->forceFill(['status' => 'spam'])->save()),
                ]),
            ])
            ->emptyStateHeading(__('No requests yet'))
            ->emptyStateDescription(__('Messages from the contact and "Book a demo" form on the landing page arrive here.'));
    }

    public static function getPages(): array
    {
        return ['index' => ContactRequestResource\ManageContactRequests::route('/')];
    }
}
