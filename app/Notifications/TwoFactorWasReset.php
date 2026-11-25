<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The reason stays in the activity log: it may quote a private support conversation. */
class TwoFactorWasReset extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $when) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject(__('Your two-factor authentication was reset'))
            ->line(__('The two-factor authentication on your :brand account was reset on :when (UTC).', ['brand' => config('app.name'), 'when' => $this->when]))
            ->line(__('You were signed out everywhere. Sign in with your password to set it up again.'))
            ->action(__('Sign in'), route('login'))
            ->line(__('If you did not ask for this, change your password now and contact us.'));

        return config('dinein.support_email') ? $mail->line(__('Support: :email', ['email' => config('dinein.support_email')])) : $mail;
    }
}
