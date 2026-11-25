<?php

declare(strict_types=1);

namespace App\Support\Design;

/** Geometry for charts. Every position is a percentage, so a chart fits any width. */
final readonly class Plot
{
    /** @param list<float> $ticks */
    private function __construct(public float $max, public array $ticks) {}

    /** @param list<int|float> $values */
    public static function upTo(array $values): self
    {
        $top = max(1, ...$values);
        $step = 10 ** floor(log10($top / 4));

        foreach ([1, 2, 2.5, 5, 10] as $nice) {
            if ($step * $nice * 4 >= $top) {
                $step *= $nice;
                break;
            }
        }

        $step = max($step, 1);
        $ticks = [];

        for ($tick = 0.0; $tick < $top + $step; $tick += $step) {
            $ticks[] = $tick;
        }

        return new self(end($ticks), $ticks);
    }

    public function height(int|float $value): float
    {
        return round($value / $this->max * 100, 3);
    }

    /** @param list<int|float> $values */
    public function line(array $values): string
    {
        $last = max(1, count($values) - 1);

        return implode(' ', array_map(
            fn (int|float $value, int $i): string => ($i === 0 ? 'M' : 'L').round($i / $last * 100, 3).' '.round(100 - $this->height($value), 3),
            $values, array_keys($values),
        ));
    }

    public static function short(float $value): string
    {
        return match (true) {
            $value >= 1_000_000 => round($value / 1_000_000, 1).'M',
            $value >= 10_000 => round($value / 1_000, 1).'K',
            default => number_format($value),
        };
    }
}
