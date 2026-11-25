<?php

declare(strict_types=1);

return [
    // Bearer tokens only. A browser session must never authenticate an API request.
    'guard' => [],

    'stateful' => [],

    // Minutes. Tokens also carry their own expiry.
    'expiration' => 60 * 24 * 90,

    'token_prefix' => env('SANCTUM_TOKEN_PREFIX', 'din_'),

    'middleware' => [],
];
