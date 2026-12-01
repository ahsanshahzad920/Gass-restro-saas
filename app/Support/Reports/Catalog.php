<?php

declare(strict_types=1);

namespace App\Support\Reports;

/** Every report, grouped as the Reports navigation shows them. */
final class Catalog
{
    /** @return array<string, array{label: string, icon: string, module: string|null}> */
    public static function groups(): array
    {
        return [
            'sales' => ['label' => __('Sales'), 'icon' => 'lucide-chart-no-axes-column', 'module' => 'reports'],
            'pos' => ['label' => __('POS'), 'icon' => 'lucide-calculator', 'module' => 'pos'],
            'giftcards' => ['label' => __('Gift cards'), 'icon' => 'lucide-gift', 'module' => 'growth'],
            'inventory' => ['label' => __('Inventory'), 'icon' => 'lucide-wheat', 'module' => 'inventory'],
            'loyalty' => ['label' => __('Loyalty'), 'icon' => 'lucide-award', 'module' => 'growth'],
            'reservations' => ['label' => __('Reservations'), 'icon' => 'lucide-calendar-clock', 'module' => 'reservations'],
        ];
    }

    /** @return array<string, Report> */
    public static function all(): array
    {
        $all = [];
        foreach ([...SalesReports::all(), ...OperationsReports::all(), ...LoyaltyReports::all()] as $report) {
            $all[$report->key] = $report;
        }

        return $all;
    }

    /** @return array<string, Report> */
    public static function group(string $group): array
    {
        return array_filter(self::all(), fn (Report $r): bool => $r->group === $group);
    }
}
