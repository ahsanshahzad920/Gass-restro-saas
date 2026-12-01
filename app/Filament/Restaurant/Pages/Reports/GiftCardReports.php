<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Pages\Reports;

use App\Filament\Restaurant\Reports\ReportGroupPage;

class GiftCardReports extends ReportGroupPage
{
    protected static ?string $slug = 'reports/giftcards';

    protected static ?int $navigationSort = 3;

    public static function group(): string
    {
        return 'giftcards';
    }
}
