<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CustomerVerifyEmail extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $restaurant, public readonly string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->from((string) config('mail.from.address'), $this->restaurant)
            ->subject(__('Confirm your email for :restaurant', ['restaurant' => $this->restaurant]))
            ->line(__('Confirm your email address to finish setting up your account at :restaurant.', ['restaurant' => $this->restaurant]))
            ->action(__('Confirm email'), $this->url)
            ->salutation($this->restaurant);
    }
}
