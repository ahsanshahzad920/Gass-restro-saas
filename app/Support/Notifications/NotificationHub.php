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
        $drivers = [new PlatformMail, new SmtpMail];

        return array_column(array_map(fn (Driver $d): array => [$d->key(), $d], $drivers), 1, 0);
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
