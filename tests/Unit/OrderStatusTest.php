<?php

declare(strict_types=1);

use App\Enums\OrderStatus;
use App\Enums\OrderType;

it('sends delivery orders out before completing them', function (): void {
    expect(OrderStatus::Ready->canBecome(OrderStatus::OutForDelivery, OrderType::Delivery))->toBeTrue()
        ->and(OrderStatus::Ready->canBecome(OrderStatus::Completed, OrderType::Delivery))->toBeFalse();
});

it('completes pickup and table orders straight from ready', function (OrderType $type): void {
    expect(OrderStatus::Ready->canBecome(OrderStatus::Completed, $type))->toBeTrue()
        ->and(OrderStatus::Ready->canBecome(OrderStatus::OutForDelivery, $type))->toBeFalse();
})->with([OrderType::Pickup, OrderType::DineIn]);

it('never leaves a final status', function (OrderStatus $status): void {
    expect($status->isFinal())->toBeTrue()->and($status->nextStatuses(OrderType::Delivery))->toBe([]);
})->with([OrderStatus::Completed, OrderStatus::Cancelled]);

it('cannot skip steps', function (): void {
    expect(OrderStatus::New->canBecome(OrderStatus::Ready, OrderType::Pickup))->toBeFalse()
        ->and(OrderStatus::AwaitingPayment->canBecome(OrderStatus::Accepted, OrderType::Pickup))->toBeFalse();
});
