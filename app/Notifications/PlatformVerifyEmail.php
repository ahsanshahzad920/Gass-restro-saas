<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

class PlatformVerifyEmail extends VerifyEmail implements ShouldQueue
{
    use Queueable;

    /** @param string $url */
    protected function buildMailMessage($url): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Confirm your email for :brand', ['brand' => config('app.name')]))
            ->line(__('Confirm your email address to finish creating your account.'))
            ->action(__('Confirm email'), $url)
            ->line(__('If you did not sign up, you can ignore this message.'));
    }
}
