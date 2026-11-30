<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Pages;

use App\Models\NotificationChannel;
use App\Support\Notifications\NotificationHub;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Throwable;
use UnitEnum;

/**
 * How the restaurant sends email (more channels in later waves). Secrets are encrypted,
 * never shown again, and kept when the field is left empty.
 *
 * @property-read Schema $form
 */
class NotificationSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'lucide-send';

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 40;

    protected static ?string $slug = 'notification-settings';

    protected string $view = 'filament.restaurant.form-page';

    /** @var array<string, mixed> */
    public array $data = [];

    public static function getNavigationLabel(): string
    {
        return __('Sending');
    }

    public function getTitle(): string
    {
        return __('How we send notifications');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('notifications.edit') ?? false;
    }

    public function mount(): void
    {
        $setup = app(NotificationHub::class)->mailSetup();
        $config = $setup->config ?? [];
        $hub = app(NotificationHub::class);
        $values = ['driver' => $setup->driver ?? 'platform', 'is_enabled' => $setup->is_enabled ?? true];

        foreach ($hub->drivers() as $driver) {
            foreach ($driver->fields() as $name => $field) {
                $values[$driver->key().'__'.$name] = ($field['secret'] ?? false) ? null : ($config[$name] ?? null);
            }
        }

        $this->form->fill($values);
    }

    public function form(Schema $schema): Schema
    {
        $hub = app(NotificationHub::class);
        $saved = app(NotificationHub::class)->mailSetup()->config ?? [];
        $fields = [];

        foreach ($hub->drivers() as $driver) {
            foreach ($driver->fields() as $name => $field) {
                $input = TextInput::make($driver->key().'__'.$name)->label($field['label'])
                    ->visible(fn (Get $get): bool => $get('driver') === $driver->key())
                    ->required(fn (Get $get): bool => ($field['required'] ?? false) && $get('driver') === $driver->key());

                if ($field['secret'] ?? false) {
                    $input->password()->revealable()->autocomplete('new-password')
                        ->placeholder(filled($saved[$name] ?? null) ? __('Saved. Leave empty to keep it.') : null);
                }

                $fields[] = $input;
            }
        }

        return $schema->statePath('data')->components([
            Section::make(__('Email'))->columns(2)->schema([
                Select::make('driver')->label(__('Send email with'))->native()->live()->required()
                    ->options(collect($hub->drivers())->map(fn ($d) => $d->label())->all()),
                Toggle::make('is_enabled')->label(__('Send email')),
                ...$fields,
            ]),
            Section::make(__('Text messages, WhatsApp and push'))->schema([])
                ->description(__('These arrive with the ordering and booking features.')),
        ]);
    }

    public function save(): void
    {
        $state = $this->form->getState();
        $driver = app(NotificationHub::class)->drivers()[$state['driver']];
        $existing = NotificationChannel::query()->firstWhere('channel', 'mail');
        $old = $existing->config ?? [];
        $config = [];

        foreach ($driver->fields() as $name => $field) {
            $value = $state[$driver->key().'__'.$name] ?? null;
            $config[$name] = ($field['secret'] ?? false) && blank($value) && $existing?->driver === $driver->key() ? ($old[$name] ?? null) : $value;
        }

        NotificationChannel::query()->updateOrCreate(['channel' => 'mail'], ['driver' => $driver->key(), 'is_enabled' => (bool) $state['is_enabled'], 'config' => $config]);
        activity('settings')->causedBy(auth()->user())->event('notifications.saved')->withProperties(['driver' => $driver->key()])->log('Notification sending changed');

        Notification::make()->success()->title(__('Saved'))->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('test')->label(__('Send a test email'))->icon('lucide-send')->color('gray')
                ->action(function (): void {
                    try {
                        app(NotificationHub::class)->mail((string) auth()->user()?->email, __('Test from :name', ['name' => tenant()?->name]), __('Email from your restaurant works.'));
                        NotificationChannel::query()->where('channel', 'mail')->update(['tested_at' => now()]);
                        Notification::make()->success()->title(__('Test email sent to :email', ['email' => auth()->user()?->email]))->send();
                    } catch (Throwable) {
                        Notification::make()->danger()->title(__('The test email could not be sent'))->body(__('Check the server, port and password, then try again.'))->send();
                    }
                }),
        ];
    }
}
