<?php

declare(strict_types=1);

namespace App\Support\Notifications\Drivers;

use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;

/** The restaurant's own mail server. The password is stored encrypted and never shown again. */
final class SmtpMail implements Driver
{
    public function key(): string
    {
        return 'smtp';
    }

    public function label(): string
    {
        return __('Your own mail server (SMTP)');
    }

    public function channel(): string
    {
        return 'mail';
    }

    public function fields(): array
    {
        return [
            'host' => ['label' => __('Server'), 'required' => true],
            'port' => ['label' => __('Port'), 'required' => true],
            'username' => ['label' => __('Username')],
            'password' => ['label' => __('Password'), 'secret' => true],
            'from_address' => ['label' => __('Sender address'), 'required' => true],
            'from_name' => ['label' => __('Sender name')],
        ];
    }

    public function send(string $to, string $subject, string $body, array $config): void
    {
        $mailer = Mail::build([
            'transport' => 'smtp',
            'host' => (string) $config['host'],
            'port' => (int) $config['port'],
            'username' => $config['username'] ?? null,
            'password' => $config['password'] ?? null,
            'timeout' => 10,
        ]);

        $mailer->raw($body, function (Message $message) use ($to, $subject, $config): void {
            $message->to($to)->subject($subject)->from((string) $config['from_address'], $config['from_name'] ?? tenant()?->name);
        });
    }
}
