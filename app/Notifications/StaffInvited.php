<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\TenantRole;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class StaffInvited extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $restaurant, public readonly string $inviter, public readonly string $role, public readonly string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Join :restaurant on :brand', ['restaurant' => $this->restaurant, 'brand' => config('app.name')]))
            ->line(__(':name invited you to work at :restaurant as :role.', [
                'name' => $this->inviter, 'restaurant' => $this->restaurant, 'role' => TenantRole::tryFrom($this->role)?->label() ?? $this->role,
            ]))
            ->action(__('Accept invitation'), $this->url)
            ->line(__('The link works once and expires in :days days.', ['days' => config('dinein.invitation_days')]));
    }
}
