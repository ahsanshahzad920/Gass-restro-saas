<?php

declare(strict_types=1);

/*
 * Currencies a restaurant can trade in. One currency per restaurant, no conversion.
 * symbol: shown normally. code_symbol: shown when "Show currency code" is on, where "$" alone is ambiguous.
 * countries: a new restaurant in one of these countries starts with this currency.
 * Add a currency here (and to the currencies table) to offer it.
 */
return [
    'default' => 'USD',

    'supported' => [
        'USD' => ['name' => 'US Dollar', 'symbol' => '$', 'code_symbol' => 'US$', 'flag' => '🇺🇸', 'decimals' => 2, 'countries' => ['US']],
        'AUD' => ['name' => 'Australian Dollar', 'symbol' => '$', 'code_symbol' => 'A$', 'flag' => '🇦🇺', 'decimals' => 2, 'countries' => ['AU']],
        'CAD' => ['name' => 'Canadian Dollar', 'symbol' => '$', 'code_symbol' => 'C$', 'flag' => '🇨🇦', 'decimals' => 2, 'countries' => ['CA']],
        'PKR' => ['name' => 'Pakistani Rupee', 'symbol' => 'Rs', 'code_symbol' => 'Rs', 'flag' => '🇵🇰', 'decimals' => 0, 'countries' => ['PK']],
        'INR' => ['name' => 'Indian Rupee', 'symbol' => '₹', 'code_symbol' => '₹', 'flag' => '🇮🇳', 'decimals' => 0, 'countries' => ['IN']],
    ],
];
