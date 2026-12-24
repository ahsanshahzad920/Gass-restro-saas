<?php

declare(strict_types=1);

namespace App\Support\Notifications;

use App\Models\NotificationChannel;
use App\Models\NotificationPreference;
use App\Models\User;
use App\Support\Modules\ModuleRegistry;
use App\Support\Notifications\Drivers\Driver;
use App\Support\Notifications\Drivers\PlatformMail;
use App\Support\Notifications\Drivers\SmtpMail;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sends a restaurant's notifications to its staff: in the bell, and by email through the
 * restaurant's chosen driver. Each person picks which events reach them on which channel.
 */
final readonly class NotificationHub
{
    public const array USER_CHANNELS = ['database', 'mail'];

    public function __construct(private ModuleRegistry $registry) {}

    /** @return array<string, Driver> */
    public function drivers(): array
    {
        return array_column(array_map(fn (Driver $d): array => [$d->key(), $d], [new PlatformMail, new SmtpMail, new Drivers\MailLog]), 1, 0);
    }

    /** @return array<string, array<string, Driver>> channel => driver key => driver */
    public static function catalogue(): array
    {
        return [
            'mail' => ['platform' => new PlatformMail, 'smtp' => new SmtpMail, 'log' => new Drivers\MailLog],
            'sms' => ['twilio' => new Drivers\TwilioSms, 'log' => new Drivers\SmsLog],
            'whatsapp' => ['cloud_api' => new Drivers\WhatsAppCloud, 'log' => new Drivers\WhatsAppLog],
            'push' => ['fcm' => new Drivers\FcmPush, 'log' => new Drivers\PushLog],
        ];
    }

    /**
     * Sends on one channel with the restaurant's driver. A driver with missing credentials falls back
     * to the log driver, so nothing fails silently and nothing goes out half-configured.
     */
    public function via(string $channel, string $to, string $subject, string $body): bool
    {
        $setup = NotificationChannel::query()->where('channel', $channel)->first();
        $drivers = self::catalogue()[$channel] ?? [];

        if ($setup === null || ! $setup->is_enabled || $drivers === []) {
            return false;
        }

        $driver = $drivers[$setup->driver] ?? $drivers['log'];
        $config = $setup->config ?? [];
        foreach ($driver->fields() as $name => $field) {
            if (($field['required'] ?? false) && blank($config[$name] ?? null)) {
                $driver = $drivers['log'];
                break;
            }
        }

        $driver->send($to, $subject, $body, $config);

        return true;
    }

    /** A text to a phone: WhatsApp when it is set up, otherwise SMS. */
    public function text(string $phone, string $message): bool
    {
        return $this->via('whatsapp', $phone, tenant()->name ?? '', $message) || $this->via('sms', $phone, tenant()->name ?? '', $message);
    }

    /** @return array<string, string> Event key => label, from the manifests */
    public function events(): array
    {
        $events = [];

        foreach ($this->registry->all() as $module) {
            foreach ($module->notifications as $key => $label) {
                $events[$key] = __($label);
            }
        }

        return $events;
    }

    /**
     * Who is a plausible recipient of each event: the event is only offered to someone who holds one of
     * the listed permissions. Unlisted events (e.g. the personal "export is ready") are shown to everyone.
     * This keeps, say, the kitchen's preferences to kitchen events (new tickets, low stock) only.
     *
     * @var array<string, list<string>>
     */
    private const AUDIENCE = [
        'orders.new_online' => ['orders.viewAny', 'kds.use', 'pos.use'],
        'website.call_waiter' => ['orders.viewAny', 'pos.use'],
        'reservations.new' => ['reservations.viewAny'],
        'stock.low' => ['stock.adjust', 'ingredients.viewAny'],
        'staff.joined' => ['staff.viewAny'],
        'website.contact' => ['website.viewAny'],
        'assistant.handoff' => ['orders.viewAny', 'pos.use'],
    ];

    /**
     * The events this user may choose to receive, by their role's permissions.
     *
     * @return array<string, string>
     */
    public function eventsFor(User $user): array
    {
        return array_filter(
            $this->events(),
            fn (string $label, string $event): bool => ! isset(self::AUDIENCE[$event])
                || collect(self::AUDIENCE[$event])->contains(fn (string $permission): bool => $user->can($permission)),
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /** @return list<string> */
    public function channelsFor(User $user, string $event): array
    {
        $preference = NotificationPreference::query()->where('user_id', $user->id)->where('event', $event)->first();

        return $preference->channels ?? self::USER_CHANNELS;
    }

    public function mailSetup(): ?NotificationChannel
    {
        return NotificationChannel::query()->where('channel', 'mail')->first();
    }

    /** @param iterable<User> $users */
    public function send(iterable $users, string $event, string $title, string $body, ?string $url = null): void
    {
        foreach ($users as $user) {
            $channels = $this->channelsFor($user, $event);

            if (in_array('database', $channels, true)) {
                $bell = Notification::make()->title($title)->body($body);
                $user->notify($bell->toDatabase());
            }

            if (in_array('mail', $channels, true)) {
                $this->mail($user->email, $title, $body.($url !== null ? "\n\n".$url : ''));
            }
        }
    }

    public function mail(string $to, string $subject, string $body): void
    {
        $setup = $this->mailSetup();
        $driver = $this->drivers()[$setup !== null && $setup->is_enabled ? $setup->driver : 'platform'] ?? new PlatformMail;

        try {
            $driver->send($to, $subject, $body, $setup->config ?? []);
        } catch (Throwable $e) {
            Log::warning('Restaurant mail failed', ['tenant' => tenant()?->getTenantKey(), 'driver' => $driver->key(), 'error' => $e->getMessage()]);

            throw $e;
        }
    }
}
