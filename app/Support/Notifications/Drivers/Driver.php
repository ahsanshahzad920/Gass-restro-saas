<?php

declare(strict_types=1);

namespace App\Support\Notifications\Drivers;

/**
 * One way of delivering a message on a channel. SMS (Twilio), WhatsApp (Cloud API)
 * and push (FCM) arrive in later waves as more implementations of this.
 */
interface Driver
{
    public function key(): string;

    public function label(): string;

    /** The channel this driver serves: mail, sms, whatsapp or push. */
    public function channel(): string;

    /** @return array<string, array{label: string, secret?: bool, required?: bool, file?: bool}> */
    public function fields(): array;

    /** @param array<string, string|null> $config */
    public function send(string $to, string $subject, string $body, array $config): void;
}
