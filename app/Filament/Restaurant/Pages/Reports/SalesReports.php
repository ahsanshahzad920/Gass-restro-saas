<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Pages\Reports;

use App\Filament\Restaurant\Reports\ReportGroupPage;

class SalesReports extends ReportGroupPage
{
    protected static ?string $slug = 'reports/sales';

    protected static ?int $navigationSort = 1;

    public static function group(): string
    {
        return 'sales';
    }
}
