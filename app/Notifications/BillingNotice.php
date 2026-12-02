<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Tenant;
use App\Support\Mail\EmailTemplates;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Every subscription email to a restaurant owner: welcome, trial ending, receipt, failed payment,
 * cancelled, ended, refunded, abandoned checkout and platform announcements.
 */
class BillingNotice extends Notification implements ShouldQueue
{
    use Queueable;

    /** Skip quietly when the restaurant was deleted before the email went out. */
    public bool $deleteWhenMissingModels = true;

    /** @param array<string, string|int|null> $data */
    public function __construct(public readonly string $event, public readonly ?Tenant $tenant, public readonly array $data = [])
    {
        $this->onQueue('billing');
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $d = ['restaurant' => $this->tenant->name ?? '', ...array_map(fn ($v): string => (string) $v, $this->data)];
        $billing = $this->tenant !== null ? route('filament.restaurant.pages.billing', $this->tenant->slug) : route('signup');

        [$subject, $lines, $action, $url] = match ($this->event) {
            'welcome' => [__('Welcome to :app, :restaurant is ready', [...$d, 'app' => config('app.name')]), [__('Your restaurant account is set up. Follow the checklist in your dashboard to add your menu, choose a website theme and take your first order.'), $d['trial'] ?? '' ? __('Your free trial ends on :trial.', $d) : null], __('Open dashboard'), $this->tenant?->slug !== null ? route('filament.restaurant.pages.getting-started', $this->tenant->slug) : url('/')],
            'trial_ending' => [__('Your trial of :plan ends on :date', $d), [__('Choose how to pay before then to keep :restaurant online without a break.', $d)], __('Choose a payment method'), $billing],
            'trial_ended' => [__('Your :plan trial has ended', $d), [__(':restaurant is paused until a plan is paid for. Nothing has been deleted.', $d)], __('Pay now'), $billing],
            'receipt' => [__('Receipt :number from :app', [...$d, 'app' => config('app.name')]), [__('Thank you. We received :amount for :plan.', $d), __('Your next payment is due on :next.', $d)], __('Download invoice'), $d['invoice_url'] ?? $billing],
            'payment_failed' => [__('Payment failed for :restaurant', $d), [__('We could not take :amount for :plan.', $d), $d['reason'] ?? '' ? __('Reason: :reason', $d) : null, __('Update your payment details by :grace to keep your plan.', $d)], __('Update payment details'), $billing],
            'canceled' => [__('Your :plan plan is cancelled', $d), [$d['ends'] ?? '' ? __('You keep every feature until :ends. You can resume any time before then.', $d) : __('Your plan has ended.')], __('Open billing'), $billing],
            'ended' => [__('Your :plan plan has ended', $d), [__(':restaurant is paused until a plan is paid for. Nothing has been deleted.', $d)], __('Choose a plan'), $billing],
            'refunded' => [__('Refund of :amount', $d), [__('We refunded :amount to your original payment method. Banks usually take 5 to 10 days to show it.', $d)], __('Open billing'), $billing],
            'plan_changed' => [__('You are now on :plan', $d), [__('Your plan changed to :plan (:amount).', $d)], __('Open billing'), $billing],
            'abandoned' => [__('Finish setting up :restaurant', $d), [__('You started creating a restaurant but did not finish paying. Your details are saved.')], __('Continue'), route('signup', ['resume' => $d['signup'] ?? null])],
            default => [(string) ($d['title'] ?? config('app.name')), [(string) ($d['body'] ?? '')], __('Open dashboard'), $this->tenant !== null ? route('filament.restaurant.pages.hub', $this->tenant->slug) : url('/')],
        };

        $key = match ($this->event) {
            'trial_ending' => ($d['days'] ?? '3') === '1' ? 'trial_ending_1d' : 'trial_ending_3d',
            'welcome', 'receipt', 'payment_failed', 'canceled', 'plan_changed' => $this->event,
            default => null,
        };
        $headers = function ($m) use ($key): void {
            $m->getHeaders()->addTextHeader('X-Template', $key ?? 'billing.'.$this->event);
            if ($this->tenant !== null) {
                $m->getHeaders()->addTextHeader('X-Tenant', (string) $this->tenant->id);
            }
        };
        if ($key !== null && ($custom = EmailTemplates::mail($key, [...$d, 'name' => (string) ($notifiable->name ?? ''), 'url' => $url])) !== null) {
            return $custom->withSymfonyMessage($headers);
        }

        $mail = (new MailMessage)->subject($subject)->withSymfonyMessage($headers);
        foreach (array_filter($lines) as $line) {
            $mail->line($line);
        }

        return $mail->action($action, $url);
    }
}
