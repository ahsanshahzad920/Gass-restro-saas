<?php

declare(strict_types=1);

namespace App\Support\Money;

use App\Models\Tenant;
use NumberFormatter;

/** How one restaurant writes money, on the server and in the browser. */
final readonly class MoneyFormat
{
    /** Menus in these currencies leave out empty decimals: Rs 12,500 rather than Rs 12,500.00. */
    private const array PLAIN_WHOLE = ['PKR', 'INR', 'BDT', 'LKR', 'NPR', 'IDR', 'PHP', 'THB', 'NGN', 'KES', 'EGP', 'RUB', 'TRY'];

    public function __construct(public string $currency, public string $locale, public ?CurrencyStyle $style = null) {}

    public static function for(Tenant $tenant): self
    {
        return new self($tenant->currency_code, $tenant->locale.($tenant->country_code ? '_'.$tenant->country_code : ''), CurrencyStyle::for($tenant));
    }

    public function format(int $minor): string
    {
        if ($this->style !== null) {
            return $this->style->format($minor);
        }

        $money = new Money($minor, $this->currency);
        // Western digits everywhere: prices are read at a glance and compared with receipts.
        $formatter = new NumberFormatter($this->locale.'@numbers=latn', NumberFormatter::CURRENCY);
        $formatter->setAttribute(NumberFormatter::FRACTION_DIGITS, $this->decimals($minor));

        return (string) $formatter->formatCurrency((float) $money->toDecimal(), $this->currency);
    }

    /** @return array<string, mixed> */
    public function forBrowser(): array
    {
        return [
            'currency' => $this->currency,
            'locale' => str_replace('_', '-', $this->locale).'-u-nu-latn',
            'exponent' => Money::exponent($this->currency),
            'plainWhole' => in_array($this->currency, self::PLAIN_WHOLE, true),
            ...($this->style !== null ? ['style' => $this->style->forBrowser()] : []),
        ];
    }

    private function decimals(int $minor): int
    {
        $exponent = Money::exponent($this->currency);

        return in_array($this->currency, self::PLAIN_WHOLE, true) && $minor % (10 ** $exponent) === 0 ? 0 : $exponent;
    }
}
