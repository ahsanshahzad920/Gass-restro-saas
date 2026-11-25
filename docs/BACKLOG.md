# Backlog

Work that was deferred on purpose. Review it at the end of every phase.

## Planned

| Item | Phase | Why it waits |
|---|---|---|
| Plan checkout, so new signups can leave "Setting up" | 5 | Needs plans and payment gateways |
| Enforce plan limits: menu items, orders per month, staff seats, branches | 5 | Needs plans |
| Enforce the custom domain plan feature | 5 | Needs plans |
| Decide what happens to a live site when its subscription ends | 5 | Needs subscriptions |
| Attach the `checkout` rate limit to the checkout route | 5 | The limit is defined, but the route is built in phase 7. Recheck there |
| Let owners change their web address, keeping the old one reserved | 6 | Needs the site settings screens |
| Custom roles per restaurant | 6 | Needs the staff management screens |
| Link earlier guest orders to a customer after email confirmation | 7 | Needs orders on the public site |
| Replace the small Blade admin screens with Filament | 8 | The actions behind them stay |
| Cache host lookups | 9 | Performance pass |
| Test real DNS checks, email delivery and certificate issuing | 10 | Needs a server and the production domain |
| Caddy on-demand TLS setup and runbook | 10 | Chosen for production |

## Later, not scheduled

| Item | Note |
|---|---|
| OTP limit for SMS | The limit covers email links today. Apply it when SMS codes exist |
| Cloudflare for SaaS | Documented option only. Needs its Custom Hostnames API |
| Multi-branch screens | The schema is ready |
| Staff API endpoints | Platform tokens exist. Restaurant endpoints come with the mobile app |

## Done

| Item | Phase |
|---|---|
| Reset of two-factor authentication by an admin or from the command line | 3 |
