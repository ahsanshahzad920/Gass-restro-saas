<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Concerns;

use App\Models\Currency;
use App\Models\Tenant;
use App\Support\Money\MoneyFormat;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\TextColumn;

/** Money is stored in minor units; people type and read it in the restaurant's currency. */
final class Money
{
    public static function decimals(): int
    {
        return (int) (Currency::query()->whereKey(tenant()->currency_code ?? 'USD')->value('decimals') ?? 2);
    }

    /** Minor units to a plain number for exports and points maths (A$12.50 → 12.5). */
    public static function major(int $minor): float
    {
        return $minor / (10 ** self::decimals());
    }

    /** Divide chart values by this to plot whole currency units. */
    public static function scale(): int
    {
        return 10 ** self::decimals();
    }

    public static function format(?int $minor): string
    {
        $tenant = tenant();

        return $minor === null || ! $tenant instanceof Tenant ? '—' : MoneyFormat::for($tenant)->format($minor);
    }

    public static function toMinor(mixed $major): int
    {
        return (int) round(((float) str_replace(',', '', (string) $major)) * (10 ** self::decimals()));
    }

    public static function field(string $name, string $label): TextInput
    {
        $decimals = self::decimals();

        return TextInput::make($name)->label(__($label))->numeric()->minValue(0)
            ->step($decimals === 0 ? '1' : '0.'.str_repeat('0', $decimals - 1).'1')
            ->prefix(fn (): string => (string) (tenant()->currency_code ?? ''))
            ->formatStateUsing(fn ($state) => $state === null || $state === '' ? null : number_format(((int) $state) / (10 ** $decimals), $decimals, '.', ''))
            ->dehydrateStateUsing(fn ($state) => $state === null || $state === '' ? null : self::toMinor($state));
    }

    public static function column(string $name, string $label): TextColumn
    {
        return TextColumn::make($name)->label(__($label))->alignEnd()->formatStateUsing(fn ($state): string => self::format($state === null ? null : (int) $state));
    }
}
