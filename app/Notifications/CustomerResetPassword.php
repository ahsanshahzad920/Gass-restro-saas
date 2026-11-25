<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CustomerResetPassword extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $restaurant, public readonly string $url, public readonly int $minutes) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->from((string) config('mail.from.address'), $this->restaurant)
            ->subject(__('Reset your password for :restaurant', ['restaurant' => $this->restaurant]))
            ->line(__('Use the button below to choose a new password. The link expires in :minutes minutes.', ['minutes' => $this->minutes]))
            ->action(__('Choose a new password'), $this->url)
            ->line(__('If you did not ask for this, you can ignore this message.'))
            ->salutation($this->restaurant);
    }
}
