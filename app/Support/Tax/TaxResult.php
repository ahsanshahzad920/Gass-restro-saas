<?php

declare(strict_types=1);

namespace App\Support\Tax;

final readonly class TaxResult
{
    /** @param array<array-key, TaxedLine> $lines */
    public function __construct(public array $lines) {}

    public function net(): int
    {
        return array_sum(array_map(fn (TaxedLine $line): int => $line->netMinor, $this->lines));
    }

    public function tax(): int
    {
        return array_sum(array_map(fn (TaxedLine $line): int => $line->taxMinor, $this->lines));
    }

    public function gross(): int
    {
        return array_sum(array_map(fn (TaxedLine $line): int => $line->grossMinor, $this->lines));
    }

    /** @return array<int, int> Tax id => total */
    public function byTax(): array
    {
        $totals = [];

        foreach ($this->lines as $line) {
            foreach ($line->taxes as $taxId => $amount) {
                $totals[$taxId] = ($totals[$taxId] ?? 0) + $amount;
            }
        }

        return $totals;
    }
}
