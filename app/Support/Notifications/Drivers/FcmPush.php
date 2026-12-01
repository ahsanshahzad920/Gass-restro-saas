<?php

declare(strict_types=1);

namespace App\Support\Notifications\Drivers;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Firebase Cloud Messaging (HTTP v1). The owner uploads the service-account JSON once (kept in the
 * encrypted channel config); we sign a short JWT with its private key, swap it for an OAuth token at
 * Google and cache that token until five minutes before it expires, so sends keep working after an hour.
 */
final class FcmPush implements Driver
{
    private const string SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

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
        return ['service_account' => ['label' => __('Service account JSON'), 'secret' => true, 'required' => true, 'file' => true]];
    }

    /** @return array{project_id: string, client_email: string, private_key: string, token_uri?: string} */
    public static function account(string $json): array
    {
        $account = json_decode($json, true);

        if (! is_array($account) || blank($account['project_id'] ?? null) || blank($account['client_email'] ?? null) || blank($account['private_key'] ?? null)) {
            throw new RuntimeException('Not a Firebase service-account file.');
        }

        return $account;
    }

    public function send(string $to, string $subject, string $body, array $config): void
    {
        $account = self::account((string) $config['service_account']);

        // $to is the device registration token.
        Http::withToken($this->token($account))->timeout(15)->post('https://fcm.googleapis.com/v1/projects/'.$account['project_id'].'/messages:send', [
            'message' => ['token' => $to, 'notification' => ['title' => $subject, 'body' => $body]],
        ])->throw();
    }

    /** @param  array{project_id: string, client_email: string, private_key: string, token_uri?: string}  $account */
    public function token(array $account): string
    {
        $key = 'fcm-token.'.sha1($account['client_email'].$account['private_key']);

        if (is_string($cached = Cache::get($key))) {
            return $cached;
        }

        $uri = $account['token_uri'] ?? 'https://oauth2.googleapis.com/token';
        $now = time();
        $encode = fn (string $data): string => rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
        $unsigned = $encode((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT'])).'.'
            .$encode((string) json_encode(['iss' => $account['client_email'], 'scope' => self::SCOPE, 'aud' => $uri, 'iat' => $now, 'exp' => $now + 3600]));

        if (! openssl_sign($unsigned, $signature, $account['private_key'], OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('The service-account private key could not sign.');
        }

        $response = Http::asForm()->timeout(15)->post($uri, [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $unsigned.'.'.$encode($signature),
        ])->throw();

        $token = (string) $response->json('access_token');
        Cache::put($key, $token, max(60, (int) $response->json('expires_in', 3600) - 300));

        return $token;
    }
}
