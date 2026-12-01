<?php

declare(strict_types=1);

namespace App\Support\Notifications\Drivers;

use Illuminate\Support\Facades\Log;

final class MailLog implements Driver
{
    public function key(): string
    {
        return 'log';
    }

    public function label(): string
    {
        return __('Log (testing)');
    }

    public function channel(): string
    {
        return 'mail';
    }

    public function fields(): array
    {
        return [];
    }

    public function send(string $to, string $subject, string $body, array $config): void
    {
        // Writes the message to the application log instead of sending it.
        Log::info('Notification (mail, log driver)', ['to' => $to, 'subject' => $subject, 'body' => $body]);
        unset($config);
    }
}
