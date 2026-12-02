<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Models\SentEmail;
use Illuminate\Mail\Events\MessageSent;

/** Keeps a copy of every email we send (Platform › Sent emails): recipient, subject, template, restaurant and body. */
final class RecordSentEmail
{
    public function handle(MessageSent $event): void
    {
        $message = $event->message;
        $headers = $message->getHeaders();
        $tenant = $headers->get('X-Tenant')?->getBodyAsString();

        rescue(fn () => SentEmail::query()->create([
            'to' => mb_substr(implode(', ', array_map(fn ($a) => $a->getAddress(), $message->getTo())), 0, 255),
            'subject' => mb_substr((string) $message->getSubject(), 0, 255),
            'template' => $headers->get('X-Template')?->getBodyAsString(),
            'tenant_id' => is_numeric($tenant) ? (int) $tenant : null,
            'status' => 'sent',
            'mailer' => (string) config('mail.default'),
            'html' => is_string($message->getHtmlBody()) ? $message->getHtmlBody() : (string) $message->getTextBody(),
        ]), report: false);
    }
}
