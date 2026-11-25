<?php

declare(strict_types=1);

namespace App\Enums;

enum OrderStatus: string
{
    /** Placed but waiting on an online payment. Never shown on the live order board. */
    case AwaitingPayment = 'awaiting_payment';
    case New = 'new';
    case Accepted = 'accepted';
    case Preparing = 'preparing';
    case Ready = 'ready';
    case OutForDelivery = 'out_for_delivery';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    /** @return list<self> */
    public function nextStatuses(OrderType $type): array
    {
        return match ($this) {
            self::AwaitingPayment => [self::New, self::Cancelled],
            self::New => [self::Accepted, self::Cancelled],
            self::Accepted => [self::Preparing, self::Cancelled],
            self::Preparing => [self::Ready, self::Cancelled],
            self::Ready => $type === OrderType::Delivery
                ? [self::OutForDelivery, self::Cancelled]
                : [self::Completed, self::Cancelled],
            self::OutForDelivery => [self::Completed, self::Cancelled],
            self::Completed, self::Cancelled => [],
        };
    }

    public function canBecome(self $next, OrderType $type): bool
    {
        return in_array($next, $this->nextStatuses($type), true);
    }

    public function isFinal(): bool
    {
        return $this === self::Completed || $this === self::Cancelled;
    }

    /**
     * Columns of the live order board, in order.
     *
     * @return list<self>
     */
    public static function board(): array
    {
        return [self::New, self::Accepted, self::Preparing, self::Ready, self::OutForDelivery];
    }
}
