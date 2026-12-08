# Production release checklist

## 1. Environment (.env)
- `APP_ENV=production`, `APP_DEBUG=false` (check: an error page shows no stack trace), `APP_KEY` set, `APP_URL=https://<central domain>`, `APP_CENTRAL_DOMAIN`.
- `SESSION_SECURE_COOKIE=true`, `SESSION_DOMAIN=.<central domain>`, `TRUSTED_PROXIES` for the load balancer/CDN.
- `DB_*`, `MAIL_*`, `FILESYSTEM_DISK` (+ `AWS_*` when uploads live on S3).
- Redis for cache, queue and sessions: `CACHE_STORE=redis`, `QUEUE_CONNECTION=redis`, `SESSION_DRIVER=redis`, `REDIS_*`.
- `CUSTOM_DOMAIN_IPS`, `TLS_ASK_TOKEN` (custom domains).
- Platform billing: `STRIPE_KEY`, `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET`, `PAYPAL_CLIENT_ID`, `PAYPAL_SECRET`, `PAYPAL_WEBHOOK_ID`, `PAYPAL_MODE=live`.
- Optional: `ANTHROPIC_API_KEY` (AI assistant).
- `DINEIN_DISABLE_2FA` **unset or false**.
- Logs: `LOG_CHANNEL=daily`, `LOG_LEVEL=warning` (daily files are rotated; keep 14 days).

## 2. Deploy steps
1. `composer install --no-dev --optimize-autoloader`
2. `npm ci && npm run build`
3. Check the target database, then `php artisan migrate --force`
4. `php artisan storage:link` (first deploy)
5. Caches: `php artisan optimize` (config, routes, views, events) and `php artisan filament:optimize`. This project uses no `icons:cache` (icons are inline SVG from `resources/svg`).
6. `php artisan queue:restart`
7. PHP OPcache on (`opcache.enable=1`, `opcache.validate_timestamps=0`, so reload PHP-FPM on deploy).

## 3. Workers and scheduler
- Queue worker under Supervisor (Horizon is not installed). Commit this as `/etc/supervisor/conf.d/dinein-worker.conf`:

```ini
[program:dinein-worker]
command=php /var/www/dinein/artisan queue:work redis --sleep=1 --tries=3 --max-time=3600
numprocs=2
process_name=%(program_name)s_%(process_num)02d
autostart=true
autorestart=true
stopwaitsecs=3600
user=www-data
redirect_stderr=true
stdout_logfile=/var/www/dinein/storage/logs/worker.log
```

- Scheduler: cron `* * * * * cd /var/www/dinein && php artisan schedule:run >> /dev/null 2>&1`. Platform → System health shows the heartbeat.

## 4. DNS and TLS
- A record for the central domain, and a wildcard `*.<central domain>` to the same server.
- Wildcard certificate (DNS-01 challenge); HSTS on (`Strict-Transport-Security: max-age=31536000; includeSubDomains`).
- Custom restaurant domains: on-demand TLS asks `https://<central>/internal/tls-check` with `TLS_ASK_TOKEN`.

## 5. Webhooks
- Platform billing (our own accounts): `https://<central>/webhooks/billing/stripe` and `/webhooks/billing/paypal`.
- Restaurant online payments: registered automatically in each restaurant's own Stripe / PayPal account when the owner saves keys (`/webhooks/stripe/{ulid}`, `/webhooks/paypal/{ulid}`). Needs the public HTTPS URL.
- Uber Direct: the owner pastes `https://<central>/webhooks/uber-direct/{ulid}` (shown on Back office → Delivery) into the Uber Direct dashboard.
- Uber Eats marketplace: `/webhooks/delivery/{ulid}`.

## 6. Security
- Firewall: only 80, 443 and SSH open; SSH with keys only (no passwords, no root login).
- Web root is `public/`; `.env`, `storage/` and `vendor/` are not reachable over HTTP (check `https://<central>/.env` returns 404).
- `APP_DEBUG=false` verified on a forced error.
- Rate limits are in place (login, register, password reset, OTP, checkout orders 6 per 10 min per device, webhooks 120–240/min); keep them.
- HSTS on (see 4).

## 7. Backups
- Daily database backup (`backup:run --only-db` at 01:30, already scheduled) plus uploaded files (`storage/app/public` or the S3 bucket) copied **off the server** (S3 or another provider).
- Retention: 7 daily, 4 weekly, 3 monthly (`backup:clean` at 01:00).
- Do **one tested restore** into a scratch database before launch and note how long it took.

## 8. Monitoring
- Error monitoring (Sentry or Flare) with the production DSN; alerts to the team.
- Uptime monitor on the central domain and one restaurant subdomain (e.g. `https://<restaurant>.<central>/menu`), every 1–5 minutes.

## 9. Mail
- SPF, DKIM and DMARC records for the sending domain.
- Test: password reset, customer email confirmation, reservation and order emails land in a Gmail **inbox** (not spam).

## 10. Rollback plan
- Keep the previous release folder (or Git tag) and its `vendor/` + built assets; switch the symlink back and reload PHP-FPM, then `php artisan queue:restart`.
- Database: take a backup right before `migrate`. Roll back a release's migrations with `php artisan migrate:rollback --step=N` only if they are reversible.
- **Not reversible:** `2026_12_12_000070_seed_dietary_tags_and_allergens` (adds reference rows; `down()` does nothing, which is harmless). Rolling back `2026_12_12_000080_restaurant_online_payments` or `2026_12_12_000090_uber_direct_delivery` **drops** payment status, payment references and Uber delivery columns: restore from the pre-deploy backup instead if orders were taken.

## 11. Pre-launch data
- Remove demo/test data: baobab orders #1–#3 and the "QA Tester" customer; demo restaurants that are not needed.
- Real platform settings: support email, seller / ABN details on invoices.
- Legal pages reviewed by a lawyer (the Privacy page is still marked **Draft**; Terms too if not reviewed).

## 12. Verify after deploy
- Staff login with 2FA; a restaurant subdomain over HTTPS.
- `robots.txt`, `sitemap.xml`, `llms.txt` on the central domain and one restaurant.
- Back office → Online payments: test keys → "Connected" with no webhook error.
- Test orders by card and PayPal: they reach the KDS only after payment; one refund.
- A reservation with its confirmation email; queue jobs processed; Platform → Webhooks shows events.
- Back-office times in the restaurant's timezone.
