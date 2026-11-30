<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Channels\DatabaseChannel;
use Illuminate\Notifications\Notification;

/** Stamps in-app notifications with the restaurant they belong to, so the bell never mixes restaurants. */
final class TenantDatabaseChannel extends DatabaseChannel
{
    /** @return array<string, mixed> */
    protected function buildPayload($notifiable, Notification $notification): array
    {
        return parent::buildPayload($notifiable, $notification) + ['tenant_id' => tenant()?->getTenantKey()];
    }
}
