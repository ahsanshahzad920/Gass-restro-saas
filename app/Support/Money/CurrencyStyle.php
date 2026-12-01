<?php

declare(strict_types=1);

namespace App\Support\Money;

use App\Models\Tenant;
use App\Support\Settings\TenantSettings;

/**
 * How one restaurant writes its currency: symbol (or code symbol such as A$), its position,
 * decimals shown and the thousands separator. Amounts stay in integer minor units; showing
 * fewer decimals only rounds what is displayed, never what is stored or added up.
 */
final readonly class CurrencyStyle
{
    public const array SEPARATORS = ['comma' => ',', 'dot' => '.', 'space' => ' ', 'none' => ''];

    public function __construct(
        public string $code,
        public string $symbol,
        public string $position = 'before',
        public int $decimals = 2,
        public string $thousands = ',',
    ) {}

    /** @return array<string, array<string, mixed>> */
    public static function supported(): array
    {
        return (array) config('currencies.supported', []);
    }

    public static function isSupported(string $code): bool
    {
        return array_key_exists($code, self::supported());
    }

    /** The currency of a country, or the default. */
    public static function forCountry(?string $country): string
    {
        foreach (self::supported() as $code => $currency) {
            if ($country !== null && in_array(strtoupper($country), (array) $currency['countries'], true)) {
                return $code;
            }
        }

        return (string) config('currencies.default', 'USD');
    }

    public static function for(Tenant $tenant): ?self
    {
        $code = $tenant->currency_code;

        if (! self::isSupported($code)) {
            return null;
        }

        $read = function () use ($code): self {
            $settings = app(TenantSettings::class);
            $currency = self::supported()[$code];

            return new self(
                $code,
                (bool) $settings->get('money.show_code') ? (string) $currency['code_symbol'] : (string) $currency['symbol'],
                (string) $settings->get('money.position'),
                ($d = (string) $settings->get('money.decimals')) === 'auto' ? (int) $currency['decimals'] : max(0, min(3, (int) $d)),
                self::SEPARATORS[(string) $settings->get('money.thousands')] ?? ',',
            );
        };

        return tenant()?->getTenantKey() === $tenant->getTenantKey() ? $read() : $tenant->run($read);
    }

    public function format(int $minor): string
    {
        $exponent = Money::exponent($this->code);
        $value = round(abs($minor) / (10 ** $exponent), $this->decimals);
        $number = number_format($value, $this->decimals, $this->thousands === '.' ? ',' : '.', $this->thousands);
        // Letters need a space: "Rs 1,200"; signs do not: "$12.00".
        $space = preg_match('/\p{L}$/u', $this->symbol) === 1 || $this->position === 'after' ? ' ' : '';
        $text = $this->position === 'after' ? $number.' '.$this->symbol : $this->symbol.$space.$number;

        return ($minor < 0 ? '-' : '').$text;
    }

    /** @return array{symbol: string, position: string, decimals: int, thousands: string} */
    public function forBrowser(): array
    {
        return ['symbol' => $this->symbol, 'position' => $this->position, 'decimals' => $this->decimals, 'thousands' => $this->thousands];
    }
}
