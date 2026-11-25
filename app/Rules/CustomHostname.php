<?php

declare(strict_types=1);

namespace App\Rules;

use App\Support\Tenancy\HostResolver;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class CustomHostname implements ValidationRule
{
    private const array SPECIAL_USE = ['localhost', 'local', 'internal', 'test', 'example', 'invalid', 'onion', 'arpa', 'lan', 'home', 'corp'];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $host = is_string($value) ? self::normalise($value) : '';
        $labels = explode('.', $host);
        $valid = strlen($host) <= 200
            && count($labels) >= 2
            && filter_var($host, FILTER_VALIDATE_IP) === false
            && filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false
            && preg_match('/^[a-z][a-z0-9-]*[a-z0-9]$/', end($labels)) === 1
            && ! in_array(end($labels), self::SPECIAL_USE, true);

        if (! $valid) {
            $fail(__('Enter a domain such as menu.yourrestaurant.com, without https:// or a path.'));
        } elseif (app(HostResolver::class)->isPlatformHost($host)) {
            $fail(__('That domain belongs to the platform.'));
        }
    }

    public static function normalise(string $value): string
    {
        $host = strtolower(rtrim(trim($value), '.'));
        $ascii = $host === '' ? false : idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);

        return $ascii === false ? $host : $ascii;
    }
}
