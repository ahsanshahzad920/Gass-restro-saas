<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Support\Mail\EmailTemplates;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Emails about a platform account: invite, access updated, deactivated, two-factor reset, new sign-in. */
class PlatformAccountNotice extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param array<string, string|null> $data */
    public function __construct(public readonly string $event, public readonly array $data = []) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $app = (string) config('app.name');
        $d = array_map(fn ($v): string => (string) $v, $this->data);

        $template = ['invite' => 'platform_invite', 'owner_invite' => 'owner_invite'][$this->event] ?? null;
        if ($template !== null && ($custom = EmailTemplates::mail($template, [...$d, 'name' => (string) ($notifiable->name ?? '')])) !== null) {
            return $custom;
        }

        return match ($this->event) {
            'owner_invite' => (new MailMessage)->subject(__('Your restaurant :restaurant is ready on :app', ['restaurant' => $d['restaurant'] ?? '', 'app' => $app]))
                ->line(__('Hi :name, we created :restaurant for you. Set your password to sign in.', ['name' => (string) ($notifiable->name ?? ''), 'restaurant' => $d['restaurant'] ?? '']))
                ->action(__('Set password'), $d['url'] ?? url('/')),
            'invite' => (new MailMessage)->subject(__('You are invited to the :app platform', ['app' => $app]))
                ->line(__(':by invited you to the :app platform team as :roles.', ['by' => $d['by'] ?? $app, 'app' => $app, 'roles' => $d['roles'] ?? '']))
                ->line(__('Set your password, then set up two-factor authentication. The link works for :hours hours.', ['hours' => $d['hours'] ?? 72]))
                ->action(__('Accept invitation'), $d['url'] ?? url('/')),
            'access_updated' => (new MailMessage)->subject(__('Your access was updated'))
                ->line(__('Your access to the :app platform changed.', ['app' => $app]))
                ->line(($d['roles'] ?? '') !== '' ? __('Your roles: :roles', ['roles' => $d['roles']]) : __('Your permissions were changed.'))
                ->action(__('Open the platform'), url('/admin')),
            'deactivated' => (new MailMessage)->subject(__('Your :app platform account was deactivated', ['app' => $app]))
                ->line(__('You have been signed out everywhere. Contact a Super admin if you think this is a mistake.')),
            'two_factor_reset' => (new MailMessage)->subject(__('Your two-factor authentication was reset'))
                ->line(__('Set it up again the next time you sign in. If you did not expect this, tell a Super admin at once.')),
            'new_device' => (new MailMessage)->subject(__('New sign-in to your :app platform account', ['app' => $app]))
                ->line(__('Signed in from :device (IP :ip) at :time.', ['device' => $d['device'] ?? '?', 'ip' => $d['ip'] ?? '?', 'time' => $d['time'] ?? now()->toDayDateTimeString()]))
                ->line(__('If this was not you, change your password and tell a Super admin.')),
            default => (new MailMessage)->subject($app)->line($d['body'] ?? ''),
        };
    }
}
