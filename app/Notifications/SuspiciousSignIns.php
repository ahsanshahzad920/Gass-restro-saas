<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Listeners\RecordAuthEvents;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Emailed to a restaurant owner when someone on their team has many failed sign-ins. */
final class SuspiciousSignIns extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Tenant $tenant, public User $person, public int $failures, public string $ip) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Repeated failed sign-ins at :restaurant', ['restaurant' => $this->tenant->name]))
            ->line(__(':count failed sign-ins for :name (:email) in the last :minutes minutes, most recently from :ip.', [
                'count' => $this->failures, 'name' => $this->person->name, 'email' => $this->person->email,
                'minutes' => RecordAuthEvents::WINDOW_MINUTES, 'ip' => $this->ip,
            ]))
            ->line(__('If this was not them, ask them to change their password. You can also sign them out of every device from the staff screen.'));
    }
}
