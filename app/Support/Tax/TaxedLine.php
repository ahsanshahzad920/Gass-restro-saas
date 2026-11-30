<?php

declare(strict_types=1);

namespace App\Support\Tax;

/** One line after tax. This breakdown is what gets stored on the order line. */
final readonly class TaxedLine
{
    /** @param array<int, int> $taxes Tax id => amount in minor units */
    public function __construct(
        public string $key,
        public int $netMinor,
        public int $taxMinor,
        public int $grossMinor,
        public array $taxes,
    ) {}
}
