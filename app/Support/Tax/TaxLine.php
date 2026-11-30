<?php

declare(strict_types=1);

namespace App\Support\Tax;

final readonly class TaxLine
{
    /**
     * @param  int  $amountMinor  Unit price times quantity, after line discounts
     * @param  array<int, int>  $rates  Tax id => rate in millionths
     */
    public function __construct(
        public string $key,
        public int $amountMinor,
        public array $rates,
    ) {}
}
