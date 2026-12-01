<?php

declare(strict_types=1);

namespace App\Support\Notifications\Drivers;

use Illuminate\Support\Facades\Http;

final class TwilioSms implements Driver
{
    public function key(): string
    {
        return 'twilio';
    }

    public function label(): string
    {
        return __('Twilio');
    }

    public function channel(): string
    {
        return 'sms';
    }

    public function fields(): array
    {
        return ['account_sid' => ['label' => __('Account SID'), 'required' => true], 'auth_token' => ['label' => __('Auth token'), 'secret' => true, 'required' => true], 'from' => ['label' => __('From number'), 'required' => true]];
    }

    public function send(string $to, string $subject, string $body, array $config): void
    {
        Http::asForm()->withBasicAuth((string) $config['account_sid'], (string) $config['auth_token'])->timeout(15)
            ->post('https://api.twilio.com/2010-04-01/Accounts/'.$config['account_sid'].'/Messages.json', ['From' => $config['from'], 'To' => $to, 'Body' => trim($subject."\n".$body)])->throw();
    }
}
