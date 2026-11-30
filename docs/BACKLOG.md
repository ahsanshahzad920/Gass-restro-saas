# Backlog

Work that was deferred on purpose. Review it at the end of every phase.

## Planned

| Item | Phase | Why it waits |
|---|---|---|
| Real Urdu and Arabic translations for the back office (`lang/untranslated.json`) | Before launch | Needs human translators |
| SMS (Twilio), WhatsApp (Cloud API) and push (FCM) drivers for the notification hub | W7 | Same `Driver` interface as mail |
| Importers for products, customers and ingredients | W2, W5, W6 | Staff import shows the pattern |
| Enforce the branch limit when adding branches | 5 | Needs plans |
| Panel snapshot images (the panel has axe, overflow and interaction tests, no pixel snapshots yet) | 9 | Content changes too often today |
| Plan checkout, so new signups can leave "Setting up" | 5 | Needs plans and payment gateways |
| Enforce plan limits: menu items, orders per month, staff seats, branches | 5 | Needs plans |
| Enforce the custom domain plan feature | 5 | Needs plans |
| Decide what happens to a live site when its subscription ends | 5 | Needs subscriptions |
| Attach the `checkout` rate limit to the checkout route | 5 | The limit is defined, but the route is built in phase 7. Recheck there |
| Branding picker, focal point editor and density choice saved on the account | 6 | The engine, actions and components exist. They need the owner screens |
| Keep the order board, kitchen display and POS on our own Livewire pages | 6 | Filament panels are too heavy for the size budget. See the phase 3 report |
| Connect the new order cue to live events | 6 | Needs Reverb and the order board |
| Load only the fonts a template uses, and preload them | 7 | Needs the six templates |
| Image conversions and srcset for uploaded photos | 7 | Needs real uploads. The focal point is already stored |
| Let owners change their web address, keeping the old one reserved | 6 | Needs the site settings screens |
| Custom roles per restaurant | 6 | Needs the staff management screens |
| Link earlier guest orders to a customer after email confirmation | 7 | Needs orders on the public site |
| Replace the small Blade admin screens with Filament | 8 | The actions behind them stay |
| Cache the resolved site theme | 9 | It is built on every request today |
| Run browser tests on Linux in CI, with their own snapshots | 10 | Needs a CI service |
| Cache host lookups | 9 | Performance pass |
| Test real DNS checks, email delivery and certificate issuing | 10 | Needs a server and the production domain |
| Caddy on-demand TLS setup and runbook | 10 | Chosen for production |

## Later, not scheduled

| Item | Note |
|---|---|
| OTP limit for SMS | The limit covers email links today. Apply it when SMS codes exist |
| Cloudflare for SaaS | Documented option only. Needs its Custom Hostnames API |
| Dark mode for public sites | Not in the brief. Tokens would allow it |
| Multi-branch screens | The schema is ready |
| Staff API endpoints | Platform tokens exist. Restaurant endpoints come with the mobile app |

## Done

| Item | Phase |
|---|---|
| Design system, Filament theme, charts, branding engine | 3 |
| Reset of two-factor authentication by an admin or from the command line | 3 |
