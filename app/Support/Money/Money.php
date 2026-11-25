<?php

declare(strict_types=1);

namespace App\Support\Money;

use InvalidArgumentException;
use JsonSerializable;
use NumberFormatter;

/** Immutable amount in minor units (cents, fils, yen). Arithmetic never touches a float. */
final readonly class Money implements JsonSerializable
{
    /** ISO 4217 currencies that do not use two decimals. */
    private const array EXPONENTS = [
        'BIF' => 0, 'CLP' => 0, 'DJF' => 0, 'GNF' => 0, 'ISK' => 0, 'JPY' => 0, 'KMF' => 0,
        'KRW' => 0, 'PYG' => 0, 'RWF' => 0, 'UGX' => 0, 'VND' => 0, 'VUV' => 0, 'XAF' => 0,
        'XOF' => 0, 'XPF' => 0,
        'BHD' => 3, 'IQD' => 3, 'JOD' => 3, 'KWD' => 3, 'LYD' => 3, 'OMR' => 3, 'TND' => 3,
    ];

    public string $currency;

    public function __construct(public int $minor, string $currency)
    {
        if (preg_match('/^[A-Za-z]{3}$/', $currency) !== 1) {
            throw new InvalidArgumentException("Invalid currency code [{$currency}].");
        }

        $this->currency = strtoupper($currency);
    }

    public static function zero(string $currency): self
    {
        return new self(0, $currency);
    }

    /** Parse user input such as "12.50" exactly, without going through a float. */
    public static function fromDecimal(string $amount, string $currency): self
    {
        $exponent = self::exponent($currency);

        if (preg_match('/^(-?)(\d{1,15})(?:\.(\d+))?$/', trim($amount), $matches) !== 1) {
            throw new InvalidArgumentException("Invalid amount [{$amount}].");
        }

        $fraction = rtrim($matches[3] ?? '', '0');

        if (strlen($fraction) > $exponent) {
            throw new InvalidArgumentException("[{$amount}] has more decimals than {$currency} allows.");
        }

        $minor = (int) ($matches[2].str_pad($fraction, $exponent, '0'));

        return new self($matches[1] === '-' ? -$minor : $minor, $currency);
    }

    public static function exponent(string $currency): int
    {
        return self::EXPONENTS[strtoupper($currency)] ?? 2;
    }

    public function plus(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->minor + $other->minor, $this->currency);
    }

    public function minus(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->minor - $other->minor, $this->currency);
    }

    public function times(int $quantity): self
    {
        return new self($this->minor * $quantity, $this->currency);
    }

    /** Percentage such as "8.875", rounded half away from zero to the nearest minor unit. */
    public function percentage(string $percent): self
    {
        if (preg_match('/^\d{1,4}(\.\d{1,4})?$/', $percent) !== 1) {
            throw new InvalidArgumentException("Invalid percentage [{$percent}].");
        }

        $exact = bcdiv(bcmul((string) $this->minor, $percent, 4), '100', 6);

        return new self((int) bcround($exact, 0), $this->currency);
    }

    public function isZero(): bool
    {
        return $this->minor === 0;
    }

    /** @return numeric-string */
    public function toDecimal(): string
    {
        $exponent = self::exponent($this->currency);

        return bcdiv((string) $this->minor, bcpow('10', (string) $exponent), $exponent);
    }

    public function format(string $locale = 'en'): string
    {
        $formatter = new NumberFormatter($locale, NumberFormatter::CURRENCY);

        return (string) $formatter->formatCurrency((float) $this->toDecimal(), $this->currency);
    }

    /** @return array{minor: int, currency: string, decimal: string} */
    public function jsonSerialize(): array
    {
        return ['minor' => $this->minor, 'currency' => $this->currency, 'decimal' => $this->toDecimal()];
    }

    private function assertSameCurrency(self $other): void
    {
        if ($this->currency !== $other->currency) {
            throw new InvalidArgumentException("Cannot combine {$this->currency} with {$other->currency}.");
        }
    }
}
