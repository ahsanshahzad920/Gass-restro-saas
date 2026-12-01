<?php

declare(strict_types=1);

namespace App\Support\Notifications\Drivers;

use Illuminate\Support\Facades\Http;

final class FcmPush implements Driver
{
    public function key(): string
    {
        return 'fcm';
    }

    public function label(): string
    {
        return __('Firebase Cloud Messaging');
    }

    public function channel(): string
    {
        return 'push';
    }

    public function fields(): array
    {
        return ['project_id' => ['label' => __('Project ID'), 'required' => true], 'access_token' => ['label' => __('OAuth access token'), 'secret' => true, 'required' => true]];
    }

    public function send(string $to, string $subject, string $body, array $config): void
    {
        // $to is the device registration token.
        Http::withToken((string) $config['access_token'])->timeout(15)->post('https://fcm.googleapis.com/v1/projects/'.$config['project_id'].'/messages:send', [
            'message' => ['token' => $to, 'notification' => ['title' => $subject, 'body' => $body]],
        ])->throw();
    }
}
