<?php

declare(strict_types=1);

namespace App\Support\Tax;

use Brick\Math\BigInteger;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/**
 * Works out tax on order lines in minor units, with exact fractions until the last step.
 *
 * Rates are in millionths: 10% is 100000. Prices either include tax (Australia, GST)
 * or have it added. Rounding is per line, or once per tax over the whole order with the
 * cents shared back to lines by largest remainder, so lines always add up to the totals.
 */
final class TaxEngine
{
    public const int RATE_SCALE = 1_000_000;

    /** "10.0000" (percent, as stored on taxes.rate) to 100000. */
    public static function rate(string $percent): int
    {
        return BigRational::of($percent)->multipliedBy(10_000)->toScale(0, RoundingMode::HalfUp)->toInt();
    }

    /**
     * @param  list<TaxLine>  $lines
     * @param  'line'|'order'  $rounding
     */
    public function calculate(array $lines, bool $inclusive, string $rounding = 'line'): TaxResult
    {
        $exact = [];

        foreach ($lines as $i => $line) {
            if ($line->amountMinor < 0) {
                throw new InvalidArgumentException('Line amounts cannot be negative. Refunds reverse a stored breakdown.');
            }

            $sum = array_sum($line->rates);
            $base = $inclusive
                ? BigRational::ofFraction($line->amountMinor, self::RATE_SCALE + $sum)
                : BigRational::ofFraction($line->amountMinor, self::RATE_SCALE);

            foreach ($line->rates as $taxId => $rate) {
                $exact[$i][$taxId] = $base->multipliedBy($rate);
            }
        }

        $rounded = $rounding === 'order' ? $this->perOrder($exact) : $this->perLine($exact);
        $results = [];

        foreach ($lines as $i => $line) {
            $taxes = $rounded[$i] ?? [];
            $tax = array_sum($taxes);

            $results[$line->key] = new TaxedLine(
                key: $line->key,
                netMinor: $inclusive ? $line->amountMinor - $tax : $line->amountMinor,
                taxMinor: $tax,
                grossMinor: $inclusive ? $line->amountMinor : $line->amountMinor + $tax,
                taxes: $taxes,
            );
        }

        return new TaxResult($results);
    }

    /**
     * @param  array<int, array<int, BigRational>>  $exact
     * @return array<int, array<int, int>>
     */
    private function perLine(array $exact): array
    {
        $rounded = [];

        foreach ($exact as $i => $cells) {
            $rounded[$i] = $this->allocate($cells);
        }

        return $rounded;
    }

    /**
     * @param  array<int, array<int, BigRational>>  $exact
     * @return array<int, array<int, int>>
     */
    private function perOrder(array $exact): array
    {
        $byTax = [];

        foreach ($exact as $i => $cells) {
            foreach ($cells as $taxId => $value) {
                $byTax[$taxId][$i] = $value;
            }
        }

        $rounded = [];

        foreach ($byTax as $taxId => $cells) {
            foreach ($this->allocate($cells) as $i => $amount) {
                $rounded[$i][$taxId] = $amount;
            }
        }

        foreach ($exact as $i => $cells) {
            $rounded[$i] = array_replace(array_map(fn (): int => 0, $cells), $rounded[$i] ?? []);
        }

        return $rounded;
    }

    /**
     * Round the total half up, then give each cell its floor plus one more cent to the
     * largest remainders until the total is reached.
     *
     * @param  array<int, BigRational>  $cells
     * @return array<int, int>
     */
    private function allocate(array $cells): array
    {
        if ($cells === []) {
            return [];
        }

        $total = BigRational::sum(...array_values($cells))->toScale(0, RoundingMode::HalfUp)->toBigInteger();
        $floors = [];
        $remainders = [];

        foreach ($cells as $key => $value) {
            $floor = $value->getNumerator()->quotient($value->getDenominator());
            $floors[$key] = $floor->toInt();
            $remainders[$key] = $value->minus($floor);
        }

        $left = $total->minus(BigInteger::of(array_sum($floors)))->toInt();
        $order = array_keys($cells);
        usort($order, fn (int $a, int $b): int => $remainders[$b]->compareTo($remainders[$a]) ?: $a <=> $b);

        foreach (array_slice($order, 0, $left) as $key) {
            $floors[$key]++;
        }

        return $floors;
    }
}
