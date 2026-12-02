<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Pages;

use App\Enums\TenantRole;
use App\Models\NotificationChannel;
use App\Models\User;
use App\Support\Notifications\Drivers\FcmPush;
use App\Support\Notifications\NotificationHub;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Throwable;
use UnitEnum;

/**
 * Services & integrations: one card per channel (email, in-app, SMS, WhatsApp, push), each with an
 * active switch, a driver (always including "Log (testing)"), encrypted credentials and a test send.
 * Secrets are never sent back to the page; an empty secret field keeps the saved one.
 */
class NotificationSettings extends Page
{
    use WithFileUploads;

    protected static string|BackedEnum|null $navigationIcon = 'lucide-plug-zap';

    protected static string|UnitEnum|null $navigationGroup = 'Team & Settings';

    protected static ?int $navigationSort = 130;

    protected static ?string $slug = 'notification-settings';

    protected string $view = 'filament.restaurant.services';

    /** @var array<string, array{enabled: bool, driver: string, config: array<string, string|null>}> */
    public array $channels = [];

    /** @var array<string, string> */
    public array $testTo = [];

    /** @var array<string, array<string, TemporaryUploadedFile|null>> Credential files (e.g. a Firebase service account). */
    public array $uploads = [];

    public static function getNavigationLabel(): string
    {
        return __('Services & integrations');
    }

    public function getTitle(): string
    {
        return __('Services & integrations');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('notifications.edit') ?? false;
    }

    /** @return array<string, array{label: string, icon: string, hint: string}> */
    public function cards(): array
    {
        return [
            'mail' => ['label' => __('Email'), 'icon' => 'mail', 'hint' => __('Receipts, exports and alerts by email.')],
            'database' => ['label' => __('In-app'), 'icon' => 'bell', 'hint' => __('The bell in the back office.')],
            'sms' => ['label' => __('SMS'), 'icon' => 'message-square', 'hint' => __('Text messages, for example “your table is ready”.')],
            'whatsapp' => ['label' => __('WhatsApp'), 'icon' => 'message-circle', 'hint' => __('Used before SMS when it is active.')],
            'push' => ['label' => __('Push (FCM)'), 'icon' => 'smartphone', 'hint' => __('Phone notifications for staff apps.')],
        ];
    }

    public function mount(): void
    {
        foreach (array_keys($this->cards()) as $channel) {
            $row = NotificationChannel::query()->where('channel', $channel)->first();
            $drivers = NotificationHub::catalogue()[$channel] ?? [];
            $config = [];
            foreach (($drivers[$row->driver ?? ''] ?? reset($drivers) ?: null)?->fields() ?? [] as $name => $field) {
                $config[$name] = ($field['secret'] ?? false) ? null : ($row->config[$name] ?? null);
            }

            $this->channels[$channel] = [
                'enabled' => $row->is_enabled ?? ($channel === 'mail' || $channel === 'database'),
                'driver' => $row->driver ?? (array_key_first($drivers) ?? 'database'),
                'config' => $config,
            ];
            $this->testTo[$channel] = $channel === 'mail' ? (string) auth()->user()?->email : '';
        }
    }

    /** @return array<string, string> */
    public function driverOptions(string $channel): array
    {
        return array_map(fn ($d) => $d->label(), NotificationHub::catalogue()[$channel] ?? []);
    }

    /** @return array<string, array{label: string, secret?: bool, required?: bool, file?: bool}> */
    public function fields(string $channel): array
    {
        return (NotificationHub::catalogue()[$channel][$this->channels[$channel]['driver']] ?? null)?->fields() ?? [];
    }

    /** Firebase chosen for push but no service-account file saved: push cannot send. */
    public function pushMissingAccount(): bool
    {
        $push = NotificationChannel::query()->where('channel', 'push')->first();

        return $push !== null && $push->driver === 'fcm' && blank($push->config['service_account'] ?? null);
    }

    private function warnOwners(): void
    {
        $bell = Notification::make()->warning()->title(__('Push is off – upload a service account file'))
            ->body(__('Firebase is selected for push, but no service-account JSON is saved. Upload it in Services & integrations.'));

        foreach (User::query()->role(TenantRole::Owner->value)->get() as $owner) {
            $owner->notify($bell->toDatabase());
        }
    }

    public function hasSecret(string $channel, string $field): bool
    {
        return filled(NotificationChannel::query()->where('channel', $channel)->first()?->config[$field] ?? null);
    }

    public function save(string $channel): void
    {
        abort_unless(array_key_exists($channel, $this->cards()), 404);
        $state = $this->channels[$channel];
        $existing = NotificationChannel::query()->firstWhere('channel', $channel);
        $config = [];

        foreach ($this->fields($channel) as $name => $field) {
            $value = $state['config'][$name] ?? null;
            if (($field['file'] ?? false) && ($upload = $this->uploads[$channel][$name] ?? null) instanceof TemporaryUploadedFile) {
                $value = (string) file_get_contents($upload->getRealPath());
                try {
                    FcmPush::account($value);
                } catch (Throwable) {
                    Notification::make()->danger()->title(__('That file is not a Firebase service-account JSON.'))->send();

                    return;
                }
                $upload->delete();
                $this->uploads[$channel][$name] = null;
            }
            $config[$name] = ($field['secret'] ?? false) && blank($value) && $existing?->driver === $state['driver'] ? ($existing->config[$name] ?? null) : $value;
        }

        NotificationChannel::query()->updateOrCreate(['channel' => $channel], [
            'driver' => $channel === 'database' ? 'database' : $state['driver'], 'is_enabled' => (bool) $state['enabled'], 'config' => $config,
        ]);
        if ($this->pushMissingAccount()) {
            $this->warnOwners();
        }
        activity('settings')->causedBy(auth()->user())->event('notifications.saved')->withProperties(['channel' => $channel, 'driver' => $state['driver']])->log('Notification channel saved');
        Notification::make()->success()->title(__(':channel saved', ['channel' => $this->cards()[$channel]['label']]))->send();
    }

    public function test(string $channel): void
    {
        $this->save($channel);
        $to = trim($this->testTo[$channel] ?? '');

        try {
            if ($channel === 'database') {
                auth()->user()?->notify(Notification::make()->title(__('Test notification'))->body(__('The bell works.'))->toDatabase());
            } elseif ($to === '' || ! app(NotificationHub::class)->via($channel, $to, __('Test from :name', ['name' => tenant()->name ?? '']), __('This channel works.'))) {
                Notification::make()->warning()->title(__('Switch the channel on and enter where to send the test.'))->send();

                return;
            }
            NotificationChannel::query()->where('channel', $channel)->update(['tested_at' => now()]);
            Notification::make()->success()->title(__('Test sent'))->send();
        } catch (Throwable) {
            Notification::make()->danger()->title(__('The test could not be sent'))->body(__('Check the credentials, then try again.'))->send();
        }
    }
}
