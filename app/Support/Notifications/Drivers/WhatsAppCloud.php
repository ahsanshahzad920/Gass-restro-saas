<?php

declare(strict_types=1);

namespace App\Support\Notifications\Drivers;

use Illuminate\Support\Facades\Http;

final class WhatsAppCloud implements Driver
{
    public function key(): string
    {
        return 'cloud_api';
    }

    public function label(): string
    {
        return __('WhatsApp Cloud API');
    }

    public function channel(): string
    {
        return 'whatsapp';
    }

    public function fields(): array
    {
        return ['phone_number_id' => ['label' => __('Phone number ID'), 'required' => true], 'access_token' => ['label' => __('Access token'), 'secret' => true, 'required' => true]];
    }

    public function send(string $to, string $subject, string $body, array $config): void
    {
        Http::withToken((string) $config['access_token'])->timeout(15)->post('https://graph.facebook.com/v20.0/'.$config['phone_number_id'].'/messages', [
            'messaging_product' => 'whatsapp', 'to' => ltrim($to, '+'), 'type' => 'text', 'text' => ['body' => trim($subject."\n".$body)],
        ])->throw();
    }
}
