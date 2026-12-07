<?php

declare(strict_types=1);

namespace App\Enums;

/** Lifecycle of an AI order draft. Only the customer's Confirm button moves it to Confirmed. */
enum DraftStatus: string
{
    case Collecting = 'collecting';
    case Draft = 'draft';
    case AwaitingConfirmation = 'awaiting_confirmation';
    case Confirmed = 'confirmed';
    case Submitted = 'submitted';
    case Cancelled = 'cancelled';
    case Expired = 'expired';
    case Failed = 'failed';

    public function isOpen(): bool
    {
        return in_array($this, [self::Collecting, self::Draft, self::AwaitingConfirmation], true);
    }
}
