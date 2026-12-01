<?php

declare(strict_types=1);

use App\Support\Money\CurrencyStyle;

it('writes all five currencies, with codes, positions, separators and 0 decimals', function (CurrencyStyle $style, int $minor, string $expected): void {
    expect($style->format($minor))->toBe($expected);
})->with([
    'USD' => [new CurrencyStyle('USD', '$'), 123456, '$1,234.56'],
    'USD with code' => [new CurrencyStyle('USD', 'US$'), 1250, 'US$12.50'],
    'AUD with code' => [new CurrencyStyle('AUD', 'A$'), 2200, 'A$22.00'],
    'CAD with code' => [new CurrencyStyle('CAD', 'C$'), 99, 'C$0.99'],
    'PKR 0 decimals' => [new CurrencyStyle('PKR', 'Rs', decimals: 0), 145049, 'Rs 1,450'],
    'PKR rounds half up for display' => [new CurrencyStyle('PKR', 'Rs', decimals: 0), 145050, 'Rs 1,451'],
    'INR after, space separator' => [new CurrencyStyle('INR', '₹', 'after', 0, ' '), 12345600, '123 456 ₹'],
    'dot thousands uses comma decimals' => [new CurrencyStyle('AUD', '$', 'before', 2, '.'), 123456, '$1.234,56'],
    'negative' => [new CurrencyStyle('USD', '$'), -500, '-$5.00'],
]);
