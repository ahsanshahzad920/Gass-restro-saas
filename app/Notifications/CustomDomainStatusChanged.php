<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CustomDomainStatusChanged extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $domain, public readonly bool $connected, public readonly ?string $reason = null) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->connected
            ? (new MailMessage)->subject(__(':domain is connected', ['domain' => $this->domain]))
                ->line(__('Your domain now opens your restaurant website. The secure certificate is issued on the first visit.'))
            : (new MailMessage)->subject(__(':domain was disconnected', ['domain' => $this->domain]))
                ->line((string) $this->reason)
                ->line(__('Your website is still available at its original address.'));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return ['type' => 'domain.status', 'domain' => $this->domain, 'connected' => $this->connected, 'reason' => $this->reason];
    }
}
