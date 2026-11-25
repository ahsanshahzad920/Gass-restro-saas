<?php

declare(strict_types=1);

namespace App\Enums;

enum TenantStatus: string
{
    case Pending = 'pending';
    case PendingReview = 'pending_review';
    case Active = 'active';
    case Rejected = 'rejected';
    case Suspended = 'suspended';
    case Closed = 'closed';

    public function canBecome(self $next): bool
    {
        return in_array($next, match ($this) {
            self::Pending => [self::PendingReview, self::Active, self::Closed],
            self::PendingReview => [self::Active, self::Rejected, self::Closed],
            self::Rejected => [self::PendingReview, self::Active, self::Closed],
            self::Active => [self::Suspended, self::Closed],
            self::Suspended => [self::Active, self::Closed],
            self::Closed => [],
        }, true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Setting up'),
            self::PendingReview => __('In review'),
            self::Active => __('Live'),
            self::Rejected => __('Changes needed'),
            self::Suspended => __('Suspended'),
            self::Closed => __('Closed'),
        };
    }

    /** Whether the owner and staff can still work in the dashboard. */
    public function allowsDashboard(): bool
    {
        return $this !== self::Suspended && $this !== self::Closed;
    }
}
