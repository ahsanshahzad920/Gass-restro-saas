<?php

declare(strict_types=1);

$appUrl = (string) env('APP_URL', 'http://localhost');
$central = strtolower((string) (env('APP_CENTRAL_DOMAIN') ?: parse_url($appUrl, PHP_URL_HOST)));
$list = fn (string $key): array => array_values(array_filter(array_map('trim', explode(',', (string) env($key, '')))));

return [
    /*
     * The host serving the marketing site, dashboards and platform admin. Restaurants live on
     * subdomains of it, so changing this value moves the whole platform. It is the only place a
     * domain is configured.
     */
    'central_domain' => $central,

    'scheme' => parse_url($appUrl, PHP_URL_SCHEME) ?: 'https',

    'port' => parse_url($appUrl, PHP_URL_PORT),

    'dns' => [
        'txt_prefix' => env('CUSTOM_DOMAIN_TXT_PREFIX', '_site-verify'),
        'cname_target' => strtolower((string) env('CUSTOM_DOMAIN_CNAME', 'sites.'.$central)),
        'ips' => $list('CUSTOM_DOMAIN_IPS'),
        'pending_days' => 7,
        'max_failures' => 3,
        'max_per_tenant' => 5,
    ],

    'trusted_proxies' => $list('TRUSTED_PROXIES'),

    // Shared secret for the on-demand TLS check. The endpoint is off while this is empty.
    'tls_ask_token' => env('TLS_ASK_TOKEN'),

    'impersonation_minutes' => 60,

    'invitation_days' => 7,

    // Storage for a restaurant without a running plan, in megabytes.
    // Lets the Playwright server sign demo people in. Never set this anywhere else.
    'browser_login' => (bool) env('DINEIN_BROWSER_LOGIN', false),
    // Local/dev only: also list demo restaurants on the landing page, with a "Demo" pill.
    'landing_show_demo' => (bool) env('LANDING_SHOW_DEMO', false),
    // Local/dev only: turn two-factor enforcement off for every account. Ignored in production.
    'two_factor_disabled' => (bool) env('DINEIN_DISABLE_2FA', false),
    // Grace window (minutes) before an un-enrolled account that requires 2FA is forced to the setup
    // page. 0 = enforce immediately. A short value (e.g. 120) lets dev keep working while enrolling.
    'two_factor_grace_minutes' => (int) env('DINEIN_2FA_GRACE_MINUTES', 0),

    // Plan key used by restaurants that never had a subscription (empty = no plan, only core modules).
    'fallback_plan' => env('DINEIN_FALLBACK_PLAN', 'starter'),

    'media_default_mb' => (int) env('DINEIN_MEDIA_DEFAULT_MB', 100),

    'support_email' => env('SUPPORT_EMAIL', env('MAIL_FROM_ADDRESS')),

    'reserved_subdomains' => [
        'about', 'abuse', 'account', 'accounts', 'admin', 'administrator', 'api', 'app', 'apps', 'assets', 'auth', 'autoconfig',
        'autodiscover', 'beta', 'billing', 'blog', 'business', 'careers', 'cdn', 'checkout', 'cloud', 'cname', 'console', 'contact',
        'cpanel', 'customer', 'customers', 'dashboard', 'data', 'demo', 'dev', 'developer', 'developers', 'dns', 'docs', 'download',
        'email', 'faq', 'files', 'finance', 'forum', 'ftp', 'gateway', 'git', 'health', 'help', 'host', 'hostmaster', 'imap', 'img',
        'images', 'info', 'internal', 'invoice', 'invoices', 'jobs', 'kb', 'legal', 'live', 'login', 'logout', 'mail', 'mailer',
        'manage', 'marketing', 'media', 'mobile', 'monitor', 'mx', 'my', 'news', 'newsletter', 'noreply', 'notifications', 'ns', 'ns1',
        'ns2', 'ns3', 'oauth', 'official', 'orders', 'panel', 'partner', 'partners', 'pay', 'payment', 'payments', 'platform', 'pop',
        'pop3', 'portal', 'postmaster', 'press', 'pricing', 'privacy', 'prod', 'production', 'proxy', 'public', 'register', 'root',
        'sales', 'secure', 'security', 'server', 'shop', 'signin', 'signup', 'sites', 'smtp', 'socket', 'sql', 'ssl', 'staff',
        'stage', 'staging', 'static', 'stats', 'status', 'store', 'support', 'sysadmin', 'system', 'team', 'templates', 'terms',
        'test', 'testing', 'tls', 'trust', 'uploads', 'user', 'users', 'vpn', 'web', 'webhook', 'webhooks', 'webmail', 'webmaster',
        'websocket', 'whm', 'ws', 'www', 'www1', 'www2',
    ],

    /*
    | Branch addresses are looked up on OpenStreetMap once, after a save, so the website can show
    | a map. Set DINEIN_GEOCODING=false to keep every address on this server.
    */
    'geocoding' => env('DINEIN_GEOCODING', true),

    /*
    | Where a restaurant's pictures live. Everything a website shows -- logos, hero images,
    | section photos, the gallery, dish photos -- goes on a disk the web server serves directly,
    | because a public page cannot sign a URL. Private files belong on the `local` disk instead.
    */
    'media_disk' => env('MEDIA_DISK', 'public'),

    /*
    | A content language only appears in the public language switcher when at least this share of the
    | keys in lang/{code}.json are actually translated (value differs from the English key). This keeps
    | a half-finished translation from flipping the layout to RTL while the text is still English.
    | Typing ?lang=ar in the URL still works regardless.
    */
    'lang_switcher_min_translated' => (float) env('LANG_SWITCHER_MIN_TRANSLATED', 0.8),
];
