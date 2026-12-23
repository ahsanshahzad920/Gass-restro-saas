<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources;

use App\Enums\TenantStatus;
use App\Filament\Platform\PlatformResource;
use App\Models\Announcement;
use App\Models\Plan;
use App\Models\Tenant;
use App\Notifications\BillingNotice;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Banners in every restaurant back office (or those on chosen plans), optionally emailed to owners. */
class AnnouncementResource extends PlatformResource
{
    protected static ?string $model = Announcement::class;

    protected static string $permissionModule = 'announcements';

    protected static array $permissionAbilities = ['view_any', 'create', 'update', 'delete'];

    protected static string|BackedEnum|null $navigationIcon = 'lucide-megaphone';

    protected static string|UnitEnum|null $navigationGroup = 'Communication';

    protected static ?int $navigationSort = 10;

    public static function getModelLabel(): string
    {
        return __('announcement');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Announcements');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('title')->label(__('Title'))->required()->maxLength(120)->columnSpanFull()->live(onBlur: true),
            Textarea::make('body')->label(__('Message'))->required()->rows(4)->maxLength(2000)->columnSpanFull()->live(onBlur: true),
            Radio::make('tone')->label(__('Style'))->options(['info' => __('Information'), 'warning' => __('Warning'), 'success' => __('Good news')])->default('info')->inline()->live(),
            // Live preview of exactly how this looks in a restaurant's dashboard before publishing.
            \Filament\Forms\Components\Placeholder::make('preview')->label(__('Preview'))->columnSpanFull()
                ->content(fn (\Filament\Schemas\Components\Utilities\Get $get): \Illuminate\Support\HtmlString => new \Illuminate\Support\HtmlString(
                    view('filament.platform.announcement-preview', ['title' => $get('title'), 'body' => $get('body'), 'tone' => $get('tone') ?: 'info'])->render(),
                )),
            Select::make('plan_ids')->label(__('Restaurants on'))->multiple()->placeholder(__('Every plan'))
                ->options(fn (): array => Plan::query()->orderBy('sort')->pluck('name', 'id')->all()),
            Select::make('statuses')->label(__('Restaurant status'))->multiple()->placeholder(__('Any status'))
                ->options(collect(TenantStatus::cases())->mapWithKeys(fn (TenantStatus $s): array => [$s->value => $s->label()])->all()),
            Select::make('countries')->label(__('Countries'))->multiple()->placeholder(__('Every country'))
                ->options(fn (): array => Tenant::query()->whereNotNull('country_code')->distinct()->orderBy('country_code')->pluck('country_code', 'country_code')->all()),
            DateTimePicker::make('starts_at')->label(__('Show from')),
            DateTimePicker::make('ends_at')->label(__('Show until'))->after('starts_at'),
            Toggle::make('is_active')->label(__('Active'))->default(false)->helperText(__('Off = draft. Turn on to show it to restaurants.')),
            Toggle::make('send_email')->label(__('Also email owners (use "Send email" after saving)')),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('title')->label(__('Title'))->searchable(),
                TextColumn::make('tone')->label(__('Style'))->badge(),
                TextColumn::make('starts_at')->label(__('From'))->dateTime()->placeholder(__('Now')),
                TextColumn::make('ends_at')->label(__('Until'))->dateTime()->placeholder('—'),
                IconColumn::make('is_active')->label(__('Active'))->boolean(),
                TextColumn::make('emailed_at')->label(__('Emailed'))->since()->placeholder('—'),
                TextColumn::make('reads_count')->label(__('Read by'))->counts('reads')->numeric(),
            ])
            ->recordActions([
                EditAction::make()->mutateDataUsing(fn (array $data): array => $data),
                Action::make('email')->label(__('Send email'))->icon('lucide-send')
                    ->authorize(fn (): bool => self::allowed('announcements.send'))->visible(fn (Announcement $record): bool => $record->send_email && $record->emailed_at === null)
                    ->requiresConfirmation()
                    ->modalDescription(__('Emails every owner of a live restaurant this announcement reaches. It is sent once.'))
                    ->action(function (Announcement $record): void {
                        $n = 0;
                        foreach (Tenant::query()->with(['owner', 'liveSubscription.plan'])->has('liveSubscription')->lazy(200) as $tenant) {
                            if ($tenant->owner !== null && $record->reaches($tenant->liveSubscription?->plan, $tenant)) {
                                $tenant->owner->notify(new BillingNotice('announcement', $tenant, ['title' => $record->title, 'body' => $record->body]));
                                $n++;
                            }
                        }
                        $record->forceFill(['emailed_at' => now()])->save();
                        activity('platform')->causedBy(auth()->user())->performedOn($record)->event('announcement.sent')->withProperties(['emails' => $n])->log('Emailed announcement "'.$record->title.'" to '.$n.' owners');
                        Notification::make()->title(__('Queued :n emails.', ['n' => $n]))->success()->send();
                    }),
                DeleteAction::make(),
            ])
            ->modifyQueryUsing(fn (Builder $query) => $query);
    }

    public static function getPages(): array
    {
        return ['index' => AnnouncementResource\ManageAnnouncements::route('/')];
    }
}
