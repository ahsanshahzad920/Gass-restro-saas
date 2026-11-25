<?php

declare(strict_types=1);

use App\Support\Money\MoneyFormat;

it('writes money the way each restaurant does', function (int $minor, string $currency, string $locale, string $expected): void {
    $shown = str_replace(["\u{00a0}", "\u{202f}", "\u{200f}"], [' ', ' ', ''], (new MoneyFormat($currency, $locale))->format($minor));

    expect($shown)->toBe($expected);
})->with([
    'rupees, whole' => [1250000, 'PKR', 'en_PK', 'Rs 12,500'],
    'rupees, part' => [1250050, 'PKR', 'en_PK', 'Rs 12,500.50'],
    'rupees, Urdu' => [1250000, 'PKR', 'ur_PK', 'Rs 12,500'],
    'us dollars' => [1250000, 'USD', 'en_US', '$12,500.00'],
    'australian dollars at home' => [1250000, 'AUD', 'en_AU', '$12,500.00'],
    'australian dollars elsewhere' => [1250000, 'AUD', 'en_US', 'A$12,500.00'],
    'dinars' => [12500500, 'KWD', 'en_KW', 'KWD 12,500.500'],
    'dinars in Arabic keep western digits' => [12500500, 'KWD', 'ar_KW', '12,500.500 د.ك.'],
    'yen' => [12500, 'JPY', 'en_US', '¥12,500'],
    'locale without a country' => [1650, 'USD', 'en', '$16.50'],
]);

it('gives the browser the same rules', function (): void {
    expect((new MoneyFormat('PKR', 'en_PK'))->forBrowser())->toBe(['currency' => 'PKR', 'locale' => 'en-PK-u-nu-latn', 'exponent' => 2, 'plainWhole' => true]);
});
