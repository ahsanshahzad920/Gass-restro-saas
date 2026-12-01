<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Pages\Reports;

use App\Filament\Restaurant\Reports\ReportGroupPage;

class LoyaltyReports extends ReportGroupPage
{
    protected static ?string $slug = 'reports/loyalty';

    protected static ?int $navigationSort = 5;

    public static function group(): string
    {
        return 'loyalty';
    }
}
