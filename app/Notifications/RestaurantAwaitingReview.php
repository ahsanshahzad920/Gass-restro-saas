<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class RestaurantAwaitingReview extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Tenant $tenant) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__(':restaurant is waiting for review', ['restaurant' => $this->tenant->name]))
            ->line(__(':restaurant is ready to go live and needs your decision.', ['restaurant' => $this->tenant->name]))
            ->action(__('Review restaurant'), route('admin.restaurants.show', $this->tenant->ulid));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return ['type' => 'restaurant.awaiting_review', 'restaurant' => $this->tenant->name, 'ulid' => $this->tenant->ulid];
    }
}
