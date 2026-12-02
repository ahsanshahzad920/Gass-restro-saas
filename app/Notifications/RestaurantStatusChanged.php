<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\TenantStatus;
use App\Models\Tenant;
use App\Support\Mail\EmailTemplates;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class RestaurantStatusChanged extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Tenant $tenant, public readonly TenantStatus $status, public readonly ?string $reason = null) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $name = ['restaurant' => $this->tenant->name];
        [$subject, $line] = match ($this->status) {
            TenantStatus::Active => [__(':restaurant is live', $name), __('Your restaurant website is open to customers.')],
            TenantStatus::PendingReview => [__('We are reviewing :restaurant', $name), __('Thank you for setting up your restaurant. We check every new restaurant before it goes live and will email you as soon as we decide.')],
            TenantStatus::Rejected => [__(':restaurant needs changes', $name), __('We could not approve your restaurant yet. You can make changes and send it for review again.')],
            TenantStatus::Suspended => [__(':restaurant is suspended', $name), __('Your website and dashboard are paused. Contact us if you think this is a mistake.')],
            default => [__('Update about :restaurant', $name), __('The status of your restaurant changed to: :status', ['status' => $this->status->label()])],
        };

        if ($this->status === TenantStatus::Suspended && ($custom = EmailTemplates::mail('suspended', ['restaurant' => $this->tenant->name, 'reason' => (string) $this->reason])) !== null) {
            return $custom;
        }

        $mail = (new MailMessage)->subject($subject)->line($line);

        if ($this->reason !== null) {
            $mail->line(__('Reason: :reason', ['reason' => $this->reason]));
        }

        return $mail->action(__('Open dashboard'), route('panel.home', $this->tenant->slug));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return ['type' => 'restaurant.status', 'status' => $this->status->value, 'restaurant' => $this->tenant->name, 'reason' => $this->reason];
    }
}
