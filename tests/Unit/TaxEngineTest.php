<?php

declare(strict_types=1);

use App\Support\Tax\TaxEngine;
use App\Support\Tax\TaxLine;

$gst = 1;
$city = 2;

it('reads stored percentages', function (): void {
    expect(TaxEngine::rate('10.0000'))->toBe(100_000)->and(TaxEngine::rate('8.875'))->toBe(88_750);
});

it('takes GST out of inclusive Australian prices', function () use ($gst): void {
    $result = (new TaxEngine)->calculate([new TaxLine('jollof', 2_200, [$gst => 100_000])], inclusive: true);

    expect($result->gross())->toBe(2_200)->and($result->tax())->toBe(200)->and($result->net())->toBe(2_000);
});

it('adds several exclusive taxes', function () use ($gst, $city): void {
    $line = (new TaxEngine)->calculate([new TaxLine('a', 1_000, [$gst => 100_000, $city => 25_000])], inclusive: false)->lines['a'];

    expect($line->taxes)->toBe([$gst => 100, $city => 25])->and($line->grossMinor)->toBe(1_125);
});

it('rounds per line or once per order, and lines always add up', function (string $rounding, int $tax) use ($gst): void {
    $lines = array_map(fn (int $i) => new TaxLine("l{$i}", 105, [$gst => 100_000]), range(1, 3));
    $result = (new TaxEngine)->calculate($lines, inclusive: true, rounding: $rounding);

    expect($result->tax())->toBe($tax)
        ->and($result->byTax())->toBe([$gst => $tax])
        ->and($result->net() + $result->tax())->toBe(315);
})->with([
    // 105 / 11 = 9.545 each: 10 per line, but 28.6 rounds to 29 across the order.
    'line' => ['line', 30],
    'order' => ['order', 29],
]);

it('handles zero amounts and lines without tax', function () use ($gst): void {
    $result = (new TaxEngine)->calculate([new TaxLine('free', 0, [$gst => 100_000]), new TaxLine('water', 300, [])], inclusive: true, rounding: 'order');

    expect($result->tax())->toBe(0)->and($result->gross())->toBe(300);
});
