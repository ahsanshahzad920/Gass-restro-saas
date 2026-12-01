<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Pages\Reports;

use App\Filament\Restaurant\Reports\ReportGroupPage;

class ReservationReports extends ReportGroupPage
{
    protected static ?string $slug = 'reports/reservations';

    protected static ?int $navigationSort = 6;

    public static function group(): string
    {
        return 'reservations';
    }
}
