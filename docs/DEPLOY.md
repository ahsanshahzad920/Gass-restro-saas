# Deploying Dine In

## Queue worker (required)

Emails, payment webhooks, invoices, exports and print jobs run on the queue. Without a worker they pile up
(the Platform dashboard shows a red banner when the oldest job is older than 10 minutes).

Supervisor, `/etc/supervisor/conf.d/dinein-worker.conf`:

```ini
[program:dinein-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/dinein/artisan queue:work --queue=webhooks,billing,default --tries=3 --max-time=3600 --sleep=3
directory=/var/www/dinein
user=www-data
numprocs=2
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
stopwaitsecs=3600
redirect_stderr=true
stdout_logfile=/var/www/dinein/storage/logs/worker.log
```

Then `sudo supervisorctl reread && sudo supervisorctl update && sudo supervisorctl start dinein-worker:*`.
After every deploy: `php artisan queue:restart` (workers finish their job and pick up the new code).

Queues, highest priority first: `webhooks` (Stripe/PayPal events), `billing` (receipts, dunning emails), `default`.

## Scheduler (required)

Cron for the web user (`crontab -u www-data -e`):

```cron
* * * * * cd /var/www/dinein && php artisan schedule:run >> /dev/null 2>&1
```

It runs billing:lifecycle (hourly), permission override expiry, domain re-checks, backups, purge of restaurants
deleted more than 30 days ago, and writes a heartbeat; the dashboard warns when it has not run for 5 minutes.

## After each deploy

```bash
php artisan migrate --force          # also runs permissions:sync
php artisan optimize
php artisan queue:restart
```

## Local development

Keep `MAIL_MAILER=log` so queued demo emails never reach real inboxes. Process the queue once with
`php artisan queue:work --queue=webhooks,billing,default --stop-when-empty`.
