<?php

declare(strict_types=1);

namespace App\Support\Notifications\Drivers;

use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;

/** Sends through Dine In's own mail service, with the restaurant's name as sender name. */
final class PlatformMail implements Driver
{
    public function key(): string
    {
        return 'platform';
    }

    public function label(): string
    {
        return __('Dine In mail service');
    }

    public function channel(): string
    {
        return 'mail';
    }

    public function fields(): array
    {
        return ['from_name' => ['label' => __('Sender name')], 'reply_to' => ['label' => __('Reply-to address')]];
    }

    public function send(string $to, string $subject, string $body, array $config): void
    {
        Mail::raw($body, function (Message $message) use ($to, $subject, $config): void {
            $message->to($to)->subject($subject);
            $message->from((string) config('mail.from.address'), $config['from_name'] ?? tenant()->name ?? (string) config('mail.from.name'));

            if (filled($config['reply_to'] ?? null)) {
                $message->replyTo((string) $config['reply_to']);
            }
        });
    }
}
