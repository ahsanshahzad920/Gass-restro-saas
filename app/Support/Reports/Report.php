<?php

declare(strict_types=1);

namespace App\Support\Reports;

use Closure;

/**
 * One report: columns, rows for the filters, and an optional chart. Kept small on purpose:
 * a new report is one definition in a catalog class.
 *
 * Columns: key => [label, money|number|percent|text].
 */
final readonly class Report
{
    /**
     * @param  array<string, array{0: string, 1: string}>  $columns
     * @param  Closure(ReportFilters): list<array<string, mixed>>  $rows
     * @param  (Closure(list<array<string, mixed>>): ?array<string, mixed>)|null  $chart
     */
    public function __construct(
        public string $key,
        public string $group,
        public string $title,
        public array $columns,
        public Closure $rows,
        public ?Closure $chart = null,
        public ?string $module = null,
    ) {}

    /** Bars from two columns of the rows. @return Closure(list<array<string, mixed>>): ?array<string, mixed> */
    public static function bars(string $labelKey, string $valueKey, string $series, bool $money = false, int $limit = 31): Closure
    {
        return fn (array $rows): ?array => $rows === [] ? null : [
            'labels' => array_map(fn ($r) => (string) $r[$labelKey], array_slice($rows, 0, $limit)),
            'series' => [__($series) => array_map(fn ($r) => (int) round((float) $r[$valueKey]), array_slice($rows, 0, $limit))],
            'money' => $money,
        ];
    }
}
