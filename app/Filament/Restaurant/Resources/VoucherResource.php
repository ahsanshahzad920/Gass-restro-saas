<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources;

use App\Filament\Restaurant\Resources\VoucherResource\ManageVouchers;
use BackedEnum;
use UnitEnum;

class VoucherResource extends CouponKindResource
{
    protected static string $kind = 'voucher';

    protected static ?string $slug = 'vouchers';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-ticket';

    protected static string|UnitEnum|null $navigationGroup = 'Customers & Marketing';

    protected static ?int $navigationSort = 30;

    public static function getModelLabel(): string
    {
        return __('voucher');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Vouchers');
    }

    public static function getPages(): array
    {
        return ['index' => ManageVouchers::route('/')];
    }
}
