<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Pages\Reports;

use App\Filament\Restaurant\Reports\ReportGroupPage;

class PosReports extends ReportGroupPage
{
    protected static ?string $slug = 'reports/pos';

    protected static ?int $navigationSort = 2;

    public static function group(): string
    {
        return 'pos';
    }
}
