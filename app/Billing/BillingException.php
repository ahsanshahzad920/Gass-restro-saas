<?php

declare(strict_types=1);

namespace App\Billing;

use RuntimeException;

/** A billing call failed. The message is safe to show to the person who asked. */
final class BillingException extends RuntimeException
{
    public static function invalidWebhook(string $why): self
    {
        return new self('Invalid webhook: '.$why);
    }

    public static function notConfigured(string $gateway): self
    {
        return new self(__(':gateway is not set up yet.', ['gateway' => $gateway]));
    }
}
