# Restaurant SaaS — Security Audit (read-only)

**Scope:** code-level review of tenancy isolation, authentication, ordering, payments, integrations and secrets handling. Audited 7 December 2026. No penetration test, dependency CVE scan or production configuration review was performed. `.env` values were not read or reproduced.

Severity: **High** (likely abuse or data exposure) · **Medium** (realistic misuse or business risk) · **Low** (hardening) · **Info** (good practice observed).

## 1. Summary

The platform has a strong, layered tenant-isolation design and careful server-side pricing. The main risks are **business-logic** gaps in public online ordering: unpaid guest orders, ordering while the restaurant is closed, and limited anti-abuse on the public order form. No High-severity code defect was found in this review.

## 2. Controls observed (strengths)

| Area | Control | Evidence |
|---|---|---|
| Tenant isolation (reads) | Fail-closed global scope: a tenant model query without an active restaurant **throws** instead of returning all rows | `app/Models/Scopes/TenantScope.php` |
| Tenant isolation (writes) | `BelongsToTenant` stamps `tenant_id` and refuses writes to another restaurant | `app/Models/Concerns/BelongsToTenant.php` |
| Tenant isolation (database) | Composite `(tenant_id, id)` foreign keys on all tenant relations | live schema, `App\Support\Database\TenantSchema` |
| Tenant isolation (build) | Larastan rule `tenancy.rawQuery` rejects raw queries / scope bypasses on tenant tables | `tools/PHPStan/NoRawTenantQueriesRule.php`, `phpstan.neon` |
| Host resolution | Restaurant chosen from the request host; `X-Forwarded-Host` not trusted; custom domains require `verified_at`; a verified domain is globally unique | `bootstrap/app.php` (`trustProxies`), `HostResolver`, `domains.verified_domain` unique |
| Back-office access | Panel requires an **active membership** for the restaurant in the URL; unknown or foreign restaurants return 404 (no existence leak) | `InitializePanelTenancy::mayEnter()` |
| Sessions | Session scoped to host; customer session checked per restaurant; `users.session_version` for sign-out everywhere | `ScopeSessionToHost`, `EnsureCustomerSessionIsCurrent`, `Actions\Security\SignOutEverywhere` |
| Staff authentication | Fortify with 2FA (enforceable per restaurant), email verification, password confirmation for sensitive pages, login/2FA/reset throttles, account lockout fields | `routes/central.php`, `RateLimitServiceProvider` |
| POS PIN | 4–6 digits, hashed, unique per restaurant, 5 attempts then 5-minute lock; switches POS user only | `Actions\Staff\PosPin`, `memberships.pos_pin*` |
| Authorisation | spatie/permission with restaurant teams; generated per-resource permissions; branch access pivot | `config/permission.php`, `permissions:sync` |
| Impersonation | Signed URLs, restricted to one restaurant while active, visible banner, stop routes | `HandleImpersonation`, `Support\Tenancy\Impersonation` |
| Order integrity | Prices, options, discounts and taxes recalculated on the server; browser sends ids only; option rules enforced; idempotency keys; row locks for numbering and status changes | `PlaceOrder`, `ChangeOrderStatus`, `TakePayment` |
| Payments | Payment idempotent by `gateway_reference`; non-cash cannot exceed amount due; completion blocked with balance due | `TakePayment::pay()`, `ChangeOrderStatus` |
| Secrets at rest | `encrypted:array` casts and `$hidden` for integration config, notification channel config, gateway credentials | `Integration`, `NotificationChannel`, `TenantGateway`, `PlatformGateway` models |
| Webhooks | Delivery webhooks verified per integration secret; billing webhooks verified per gateway, logged in `webhook_events`, processed by a queued job | `DeliveryWebhookController`, `Billing\WebhookController`, `ProcessBillingWebhook` |
| Print agent | Bearer token stored as SHA-256 hash; agent sees only its own printers' jobs | `Api\PrintAgentController` |
| Downloads | Exports on a private disk via signed URL + signed-in requester still working there; backups owner-only with 24 h links | `ExportDownloadController`, `docs/modules/ARCHITECTURE.md` |
| Customer data | Order history shown only after the customer's email is verified (stops someone claiming orders by typing another person's email) | `resources/views/tenant/account.blade.php` |
| Gift cards | 12 random characters from a 30-symbol alphabet (~59 bits) via `random_int` | `Support\Growth\GiftCards::code()` |
| Bot protection | Cloudflare Turnstile on signup and contact; honeypot on website forms | `Support\Turnstile`, `WebsiteFormController` |
| Audit | Activity log with before/after, sign-in log, sent email log, webhook log | spatie/activitylog, `auth_logs`, `sent_emails`, `webhook_events` |
| Backups | Nightly DB backups with SHA-256, restore requires password + typed confirmation + automatic safety backup | `routes/console.php`, `Admin\BackupController` |

## 3. Findings

| # | Severity | Finding | Evidence | Recommendation |
|---|---|---|---|---|
| S1 | Medium | **Unpaid guest orders can be placed by anyone.** Website pickup orders need only a name; there is no payment, phone/email verification or bot challenge on `OnlineOrderPage::place()`. Limit: 6 orders / 10 min per restaurant + IP. Fake orders could waste kitchen time. | `OnlineOrderPage::place()` | Add Turnstile (already used elsewhere) or phone OTP for pickup orders; allow restaurants to require "accept" before kitchen ticket printing for website orders; optional online prepayment. |
| S2 | Medium | **Orders accepted while closed.** `PlaceOrder` does not check `opening_hours`, `special_hours` or `branches.paused_until`; only menu hours limit what is shown. A menu with no `menu_hours` is always orderable. | `PlaceOrder::handle()`, `Menu::openAt()` | Add an availability guard (opening + special hours + pause) inside `PlaceOrder` for website/table channels. |
| S3 | Low | **CSRF disabled on website cart and form endpoints** (`/site/cart/*`, `/site/*` forms) because pages are cached HTML. A third-party page could add items to a visitor's session cart or submit forms on their behalf. Impact is limited (no order is placed; forms are throttled and have a honeypot). | `routes/tenant.php` `withoutMiddleware([ValidateCsrfToken::class])` | Keep, but consider an `Origin`/`Sec-Fetch-Site` same-origin check on these routes. |
| S4 | Low | **Third-party AI processing.** The concierge sends the restaurant's menu (names, prices, descriptions, tags) and the guest's free-text question (≤ 300 chars) to the Anthropic API when a key is configured. Guests might type personal data. | `AiConciergeService::claude()` | Mention in the restaurant website privacy notice; keep the 300-char limit; do not add customer identifiers to the prompt. |
| S5 | Low | **Rate limit by IP only for online orders** can block guests behind shared networks (offices, mobile carriers) and does not stop distributed abuse. | `OnlineOrderPage::place()` | Combine IP with session/device and a challenge. |
| S6 | Low | **Branch price override silently ignored.** `branch_menu_item.price_minor` exists but `PlaceOrder` charges the base price; staff may believe a branch price applies. | `PlaceOrder::price()` | Either apply the override or hide the field. (Integrity, not a vulnerability.) |
| S7 | Info | `.env.example` ships `APP_DEBUG=true` (normal for a local template). Production values are **UNKNOWN**. | `.env.example` | Confirm `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true` and HTTPS in production. |
| S8 | Info | No dependency vulnerability scan was run in this read-only audit. | — | Run `composer audit` and `npm audit` in CI. |
| S9 | Info | Delivery/billing webhook routes are on the central domain without CSRF (correct for webhooks) and rely on signature checks in drivers. The live Uber Eats signature verification could not be exercised locally. | `UberEatsDriver::verify` | Add an integration test with a recorded signed payload. |

## 4. Data protection notes

- Personal data stored per restaurant: customer name, email, phone, optional password hash, marketing consent, order history, reservations, loyalty balances; staff accounts and sign-in logs (IP, device).
- Restaurant owners can export their data (`ExportRestaurantData`), and deleted restaurants are purged after 30 days (`tenants:purge --deleted`).
- Customer-facing account deletion: **not found** (UNKNOWN whether handled manually).
- Cookie banner with "essential only" choice is present on the website (seen in screenshots).

## 5. Items not verified

Production TLS/HTTPS setup, WAF/CDN, server hardening, database user privileges, backup storage location and encryption, log retention, secrets management in production, and the real Uber Eats/Stripe/PayPal webhook signatures.
