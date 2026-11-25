<?php

declare(strict_types=1);

use App\Support\Money\Money;

it('parses and prints decimals exactly', function (string $input, string $currency, int $minor, string $decimal): void {
    $money = Money::fromDecimal($input, $currency);

    expect($money->minor)->toBe($minor)->and($money->toDecimal())->toBe($decimal);
})->with([
    ['19.99', 'USD', 1999, '19.99'],
    ['0.07', 'usd', 7, '0.07'],
    ['5', 'USD', 500, '5.00'],
    ['-3.50', 'USD', -350, '-3.50'],
    ['1200', 'JPY', 1200, '1200'],
    ['1.250', 'KWD', 1250, '1.250'],
    ['12.50', 'PKR', 1250, '12.50'],
]);

it('rejects amounts it cannot represent', function (string $input, string $currency): void {
    Money::fromDecimal($input, $currency);
})->with([['1.999', 'USD'], ['1.5', 'JPY'], ['abc', 'USD'], ['', 'USD'], ['1e5', 'USD']])->throws(InvalidArgumentException::class);

it('rounds percentages half up', function (int $minor, string $percent, int $expected): void {
    expect((new Money($minor, 'USD'))->percentage($percent)->minor)->toBe($expected);
})->with([[1000, '8.875', 89], [1000, '10', 100], [50, '1', 1], [49, '1', 0], [333, '33.3333', 111]]);

it('adds, subtracts and multiplies', function (): void {
    $money = (new Money(250, 'USD'))->times(3)->plus(new Money(50, 'USD'))->minus(new Money(100, 'USD'));

    expect($money->minor)->toBe(700)->and($money->isZero())->toBeFalse();
});

it('refuses to mix currencies', function (): void {
    (new Money(1, 'USD'))->plus(new Money(1, 'EUR'));
})->throws(InvalidArgumentException::class);

it('formats for a locale', function (): void {
    expect((new Money(123450, 'USD'))->format('en_US'))->toBe('$1,234.50');
});
