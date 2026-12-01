<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Pages\Reports;

use App\Filament\Restaurant\Reports\ReportGroupPage;

class InventoryReports extends ReportGroupPage
{
    protected static ?string $slug = 'reports/inventory';

    protected static ?int $navigationSort = 4;

    public static function group(): string
    {
        return 'inventory';
    }
}
