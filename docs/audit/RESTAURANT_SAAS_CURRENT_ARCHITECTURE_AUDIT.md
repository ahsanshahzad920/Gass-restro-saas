# Restaurant SaaS — Current Architecture Audit

**Scope:** read-only audit of the repository at `d:\Gaas-software` (branch `main`, commit `f14d360`), audited 7 December 2026.
**Method:** source code, migrations, the live local schema (read through `information_schema` only), routes and configuration defaults. Secrets in `.env` were not read or copied.
**Product name in code:** "Dine In" (`composer.json` → `"description": "Dine In - restaurant website builder SaaS"`).

Status labels used below:

| Label | Meaning |
|---|---|
| **EXISTS** | Built and reachable from a route, screen or job |
| **PARTIAL** | Some of it is built (for example a table and model, but no screen or logic) |
| **SCHEMA ONLY** | A table and model exist, but nothing reads or writes them in application code |
| **MISSING** | Not found in the code |
| **UNKNOWN** | Could not be verified from the repository |

Related documents: [Database map](RESTAURANT_SAAS_DATABASE_MAP.md) · [Order flow](RESTAURANT_SAAS_ORDER_FLOW.md) · [API map](RESTAURANT_SAAS_API_MAP.md) · [Security audit](RESTAURANT_SAAS_SECURITY_AUDIT.md) · [AI readiness](RESTAURANT_SAAS_AI_READINESS.md) · [Product documentation](RESTAURANT_SAAS_PRODUCT_DOCUMENTATION.md)

---

## 1. Project overview

| Area | Finding | Evidence |
|---|---|---|
| Laravel | 13.44.1 | `composer.lock` (`laravel/framework v13.44.1`) |
| PHP | `^8.4.20` required; 8.4.28 locally | `composer.json`, `php -v` |
| Back-office UI | Filament 5.12.0 on Livewire 4.4.10 | `composer.lock` |
| Customer website UI | Blade themes, Alpine.js (bundled with Livewire), Tailwind CSS 4.3.5, Vite 8.3.8, Three.js 0.169 and `@google/model-viewer` 4.0 for 3D dish scenes | `package.json`, `resources/themes/*`, `resources/js/three/*` |
| React / Vue | **Not used** | No React or Vue dependency in `package.json` |
| Database | MySQL 8.0 (single shared database, 151 tables locally, 112 of them carry `tenant_id`) | `.env.example` `DB_CONNECTION=mysql`, `information_schema` |
| Multi-tenancy | `stancl/tenancy` 3.10.1 in **single-database** mode, with the project's own fail-closed scope | `app/Models/Scopes/TenantScope.php`, `docs/TENANCY.md` |
| Staff authentication | Laravel Fortify 1.44 (session), two-factor authentication, email verification | `routes/central.php`, `app/Providers/FortifyServiceProvider.php` |
| Customer authentication | Separate `customer` session guard + `api-customer` Sanctum guard | `config/auth.php` |
| API | Small JSON API under `/api/v1` (tokens, print agent, concierge); not a full ordering API | `routes/api-central.php`, `routes/api-tenant.php` |
| Admin panels | Filament panels `platform` (`/admin`) and `restaurant` (`/manage/{restaurant}`) | `app/Providers/Filament/*PanelProvider.php` |
| Customer website | Per-restaurant themed site (`fastfood`, `heritage`, `dessert`) + Livewire online-order page | `routes/tenant.php`, `resources/themes` |
| Queue | `database` driver by default; queues `webhooks`, `billing`, `default` | `config/queue.php`, `docs/DEPLOY.md` |
| Cache | `database` store by default; Redis available through `predis` | `config/cache.php`, `composer.json` |
| Real-time | Order events implement `ShouldBroadcast` on private channels, but no Reverb/Pusher package is installed; screens poll (KDS every 5 s, dashboard every 60 s) | `app/Events/Orders/OrderEvent.php`, `resources/views/filament/restaurant/kds.blade.php` |
| Storage | spatie/laravel-medialibrary with per-restaurant paths (`TenantPathGenerator`) and a per-plan byte quota (`MediaQuota`) | `app/Support/Media/*` |
| PDF | barryvdh/laravel-dompdf (subscription invoices) | `app/Billing/InvoicePdf.php` |
| Permissions | spatie/laravel-permission with teams = `tenant_id` | `config/permission.php`, `docs/modules/ARCHITECTURE.md` |
| Audit trail | spatie/laravel-activitylog + own `auth_logs` | `app/Models/Activity.php`, `app/Models/AuthLog.php` |
| Backups | spatie/laravel-backup (nightly platform DB), owner data export (zip) | `routes/console.php`, `app/Jobs/ExportRestaurantData.php` |
| Tests | 62 Pest test files (≈281 `it()/test()` blocks), Playwright browser specs, Larastan with a custom tenancy rule | `tests/`, `phpstan.neon`, `tools/PHPStan` |

### Third-party integrations found in code

| Integration | Purpose | Status | Evidence |
|---|---|---|---|
| Stripe | Platform subscription billing (restaurants paying the SaaS) | EXISTS | `app/Billing/Gateways/StripeGateway.php` |
| PayPal | Platform subscription billing | EXISTS | `app/Billing/Gateways/PayPalGateway.php` |
| Uber Eats | Receive delivery orders, menu sync, push status | EXISTS (live and fake drivers) | `app/Support/Delivery/UberEatsDriver.php`, `FakeUberEatsDriver.php` |
| Twilio SMS | Staff/guest messages (e.g. waitlist) | EXISTS (driver) | `app/Support/Notifications/Drivers/TwilioSms.php` |
| WhatsApp Cloud API | Messages | EXISTS (driver) | `app/Support/Notifications/Drivers/WhatsAppCloud.php` |
| Firebase Cloud Messaging | Push notifications | EXISTS (driver) | `app/Support/Notifications/Drivers/FcmPush.php` |
| SMTP | Restaurant's own outgoing mail | EXISTS (driver) | `app/Support/Notifications/Drivers/SmtpMail.php` |
| Anthropic Messages API | Website "What should I eat?" concierge | EXISTS (optional; rule fallback) | `app/Support/Website/AiConciergeService.php` |
| Cloudflare Turnstile | Bot check on signup / contact | EXISTS | `app/Support/Turnstile.php` |
| Customer food-order payment gateways (Stripe, PayPal, JazzCash, Easypaisa, Razorpay) | Online payment for food orders | **SCHEMA ONLY** — enum `App\Enums\PaymentGateway` and table `tenant_gateways` exist; no code reads `TenantGateway` | `grep TenantGateway app` → only the model |
| DoorDash | Link-out from the website | Link only (setting `doordash_url`) | `resources/views/website/partials/order-mode.blade.php` |

### Deployment architecture (high level)

From `docs/DEPLOY.md` and `routes/console.php`:

- One PHP application server behind a web server, MySQL database.
- **Queue worker required** (Supervisor example: `queue:work --queue=webhooks,billing,default`).
- **Scheduler required** (`* * * * * php artisan schedule:run`), running: `domains:recheck` (10 min), `billing:lifecycle` (hourly), `loyalty:expire` (03:30), `backup:clean`/`backup:run --only-db` (01:00/01:30), `tenants:purge --deleted` (02:30), `webhooks:prune`, `audit:prune`, `permissions:expire-overrides`, `sanctum:prune-expired`, a heartbeat for System health.
- Restaurants are served on `{slug}.{central-domain}` or on verified custom domains (`docs/CUSTOM-DOMAINS.md`).
- Production hosting provider, CDN, TLS provisioning details and scaling topology: **UNKNOWN** (not in the repository).

---

## 2. Backend architecture

### Layout

| Folder | Files | Role |
|---|---|---|
| `app/Models` | 134 | Eloquent models; tenant models use `Concerns\BelongsToTenant` |
| `app/Actions` | 27 | Single-purpose domain actions (`Orders\PlaceOrder`, `Orders\ChangeOrderStatus`, `Orders\TakePayment`, `Tenants\CreateTenant`, `Site\BookReservation`, …) |
| `app/Support` | 107 | Services grouped by domain (`Growth\Pricing`, `Tax\TaxEngine`, `Orders\OrderNumbers`, `Website\SiteCart`, `Notifications\NotificationHub`, `Delivery\Aggregators`, `Reports\*`, `Tenancy\*`) |
| `app/Modules` | 11 manifests | `module.php` per module: key, dependencies, plan feature, permissions, navigation, settings |
| `app/Filament` | 218 | `Platform` and `Restaurant` panels (resources, pages, widgets) |
| `app/Http/Controllers` | 26 | Central pages, website, cart, customer auth, webhooks, small API |
| `app/Http/Middleware` | 21 | Tenancy, live check, impersonation, 2FA, module gating, site locale |
| `app/Livewire` | 2 | `Signup`, `Site\OnlineOrderPage` |
| `app/Events` / `app/Listeners` | 8 / 9 | Order domain events and their reactions |
| `app/Jobs` | 4 | `CheckCustomDomain`, `ExportRestaurantData`, `ProcessBillingWebhook`, `RunDataExport` |
| `app/Billing` | 11 | Platform subscriptions: `SubscriptionService`, gateways, invoice PDF, plan limits |
| `app/Notifications` | 14 | Mail/database notifications (billing, domains, staff invites, customer verify/reset) |

**Repositories:** none. The code uses Eloquent models directly plus Action and Support classes. **Helpers:** no global helper file; `tenant()` / `tenancy()` come from stancl/tenancy.

**Traits (`app/Models/Concerns`):** `BelongsToTenant` (adds `TenantScope`, stamps `tenant_id`, refuses cross-tenant writes), `HasPublicUlid`, `HasSlugFromName`, `LogsWebsiteActivity`, `TouchesWebsite` (bumps the website cache generation).

### Route files and how they are mounted (`bootstrap/app.php`)

| Routes | Host | Middleware group |
|---|---|---|
| `routes/central.php` | central domain only | `central` = web + `EnsureCentralContext` + `ScopeSessionToHost` + `HandleImpersonation` |
| `routes/api-central.php` (`/api/v1`) | central domain | `central.api` |
| `routes/tenant.php` | every other host | `tenant` = web + `InitializeTenancyByHost` + `EnsureTenantIsLive` + `ScopeSessionToHost` + `EnsureCustomerSessionIsCurrent` + `SetSiteLocale` |
| `routes/api-tenant.php` (`/api/v1`) | restaurant hosts | `tenant.api` |
| Filament `restaurant` panel | central domain, `/manage/{restaurant}` | Filament + `InitializeFilamentTenancy` |
| Filament `platform` panel | central domain, `/admin` | Filament + platform permission checks |

### How modules communicate

1. **Actions are the single entry point** for state changes: every order channel calls `PlaceOrder::handle()`; status changes go through `ChangeOrderStatus::handle()`; money through `TakePayment::pay()/refund()`.
2. **Domain events** decouple side effects. Wiring in `app/Providers/AppServiceProvider.php`:
   - `OrderPlaced`, `PaymentCaptured` → `Listeners\Pos\QueuePrintJobs`
   - `OrderCompleted`, `OrderRefunded` → `Listeners\Inventory\DeductStockOnCompletion`
   - `OrderCompleted` → `Listeners\Growth\RewardCompletedOrders` (loyalty points)
   - `OrderStatusChanged` → `Listeners\Delivery\PushDeliveryStatus` (Uber Eats)
3. **Module gating**: `ModuleRegistry` + `TenantModules::enabled($tenant, $key)`; disabled modules hide navigation, return 404 through the `module:<key>` middleware, and skip queued listeners (`ModuleListener`, `SkipWhenModuleDisabled`).
4. **Settings**: `Support\Settings\TenantSettings::get/set($key, ?$branch)` on the `tenant_settings` table.

### Authentication and authorisation

| Guard | Driver / provider | Used by |
|---|---|---|
| `web` | session / `users` | Platform team and restaurant staff |
| `customer` | session / `customers` (provider follows the active restaurant) | Website customers |
| `api` | Sanctum / `users` | `/api/v1/me` with ability `platform` |
| `api-customer` | Sanctum / `customers` | `/api/v1/customer/me` with ability `customer` |

Authorisation: spatie/permission roles per restaurant (`Owner, Manager, Cashier, Waiter, Kitchen, Inventory, Accountant` — `App\Enums\TenantRole`), generated CRUD permissions per module (`permissions:sync`), branch access via `branch_membership`, POS PIN (hashed, lock after 5 tries; `App\Actions\Staff\PosPin`), staff 2FA enforcement per restaurant (`tenants.require_staff_two_factor`).

---

## 3. Frontend architecture

| Surface | Technology | Main files |
|---|---|---|
| SaaS landing page, blog, signup | Blade + Livewire `Signup` | `resources/views/landing`, `app/Livewire/Signup.php` |
| Restaurant website | Blade themes discovered from `resources/themes/*/theme.json` (`ThemeRegistry`); 32 shared section partials in `resources/views/website/sections` (hero, menu_grid, combos, build_your_own, reorder, reviews, promo_banners, special_offers, location_hours, newsletter …) | `app/Support/Website/*`, `resources/js/website.js`, `resources/js/website-shop.js`, `resources/css/website*.css` |
| Online ordering (menu, cart, checkout) | Livewire component `App\Livewire\Site\OnlineOrderPage` at `/order` and `/menu/{slug}` | `resources/views/livewire/site/online-order-page.blade.php` |
| Customer account | Blade: login, register, password reset, `account` (recent 10 orders, loyalty points, reservations) | `app/Http/Controllers/Site/CustomerAuthController.php`, `resources/views/tenant/account.blade.php` |
| Order tracking page | **MISSING** — the customer sees a confirmation alert with the daily order number; later status only appears in the account page list | `online-order-page.blade.php` lines 20–25 |
| Restaurant back office | Filament 5 panel (resources, custom pages for POS, KDS, Hub, reports, website editor) | `app/Filament/Restaurant` |
| Platform back office | Filament 5 panel | `app/Filament/Platform` |
| State management | Server-side: Livewire component state + Laravel session (`SiteCart`, key `site.cart`); Alpine.js for small client state; `localStorage` only for small conveniences | `app/Support/Website/SiteCart.php` |
| API integration from the site | `fetch` to `/site/cart/*` (JSON) and `/api/v1/concierge` | `resources/js/website-shop.js` |
| Reusable UI | Blade components `resources/views/components/ui/*`, `x-money`, `x-ui.alert`, icon component (Lucide static), design tokens (`resources/css/tokens.css`, `App\Support\Design\*`) | |
| Languages | English, Urdu, Arabic (RTL) translation files with a sync tool | `lang/`, `tools/lang-sync.php` |

---

## 4. Multi-tenant architecture

**Model:** one database; each restaurant is a row in `tenants`; every restaurant-owned table has `tenant_id` and a composite `(tenant_id, id)` unique key that other tables reference, so a foreign key cannot point at another restaurant's row (`App\Support\Database\TenantSchema`).

| Aspect | Implementation | Evidence |
|---|---|---|
| Tenant identification (website/API) | Request host | `App\Http\Middleware\InitializeTenancyByHost` |
| Subdomains | `{slug}.{central_domain}` → `tenants.slug` | `App\Support\Tenancy\HostResolver::resolve()` |
| Custom domains | `domains.domain` with `verified_at` not null; DNS checks by `CheckCustomDomain` job and `domains:recheck` | `app/Actions/Domains/*`, `docs/CUSTOM-DOMAINS.md` |
| Back-office identification | URL segment `/manage/{restaurant}` (slug) + active membership | `InitializeFilamentTenancy`, `InitializePanelTenancy` |
| Read isolation | Global `TenantScope` that **throws** when no restaurant is active | `app/Models/Scopes/TenantScope.php` |
| Write isolation | `BelongsToTenant` stamps `tenant_id` and refuses other tenants | `app/Models/Concerns/BelongsToTenant.php` |
| Builder guard | Closes scope-bypassing Eloquent methods | `app/Support/Database/TenantBuilder.php` |
| Static analysis | Larastan rule rejects raw queries on tenant tables | `tools/PHPStan/NoRawTenantQueriesRule.php` |
| Tenant settings | `tenant_settings` (per tenant and optional branch), `tenant_sites` (website), `tenant_modules` (toggles) | |
| Tenant cache | `App\Support\Tenancy\TenantCache` | |
| Customers | `customers.tenant_id`; unique `(tenant_id, account_email)` — a customer account belongs to one restaurant | live schema |
| Live check | `EnsureTenantIsLive` → 503 page/JSON for restaurants that are not live | |

### Exact path of a customer website request

1. Browser requests `https://{host}/menu`.
2. `bootstrap/app.php` routes every non-central host to `routes/tenant.php` with middleware group `tenant`.
3. `InitializeTenancyByHost` (forced before cookies/session in the priority list) ends any tenancy, calls `HostResolver::resolve($host)`:
   - host ends with `.{central_domain}` → `Tenant::where('slug', $sub)->first()`;
   - otherwise → `Domain::withoutTenancy()->where('domain', $host)->whereNotNull('verified_at')->first()?->tenant`;
   - nothing found → **404**.
4. `tenancy()->initialize($tenant)`; from here every tenant model query carries `WHERE tenant_id = ?`.
5. `EnsureTenantIsLive` → 503 if the restaurant is not live.
6. `ScopeSessionToHost`, `EnsureCustomerSessionIsCurrent`, `SetSiteLocale`.
7. `ServeWebsite` (for theme pages): if `tenant_sites.is_published` is false, redirect to the default online menu; otherwise share theme/site/catalog with views and serve a cached HTML page per restaurant/theme/language/content version (10 min TTL) for guests with empty carts.
8. `terminate()` ends tenancy.

Forwarded host headers are not trusted (`trustProxies` without `X-Forwarded-Host`), so the host that picks the restaurant cannot be spoofed through a proxy header.

---

## 5. Menu management

| Feature | Status | Tables / fields | Evidence |
|---|---|---|---|
| Menus (several per restaurant, per channel online/POS, per branch) | EXISTS | `menus` (`name` json, `is_online`, `is_pos`, `is_active`), `branch_menu`, `menu_category_menu` | `MenuResource`, `Menu::openAt()` |
| Menu hours (incl. past midnight) | EXISTS | `menu_hours` (`weekdays` json, `starts_at`, `ends_at`) | `Menu::openAt()` filters by `MenuHour::covers()` |
| Categories with images and order | EXISTS | `menu_categories` (`name`, `description` json, `slug`, `is_active`, `sort`) | `CategoryResource` |
| Products | EXISTS | `menu_items` (`name`/`description` json, `price_minor`, `compare_at_minor`, `cost_minor`, `prep_minutes`, `calories`, `spice_level`, `is_veg`, `is_halal`, `serves`, `contains_note`, `kitchen_station`, `is_featured`, `is_set_meal`, `sold_out_until`, `stock`, `model_glb`) | `ProductResource` |
| Images | EXISTS | media library (`media`) with focal point | `SetFocalPoint`, `FocalPoint` |
| Sizes / variants | EXISTS | `menu_item_variations` (`name`, `price_minor`, `is_default`, `is_active`) | `ProductResource` repeater "Sizes" |
| Add-ons / toppings / extras / modifiers | EXISTS as **option groups** | `addon_groups` (`min_select`, `max_select`), `addons` (`price_minor`, `max_quantity`), pivot `addon_group_menu_item` | `OptionGroupResource`; enforced in `PlaceOrder::price()` |
| Combos / meals | PARTIAL | `menu_items.is_set_meal` flag; website "make it a meal" upsell = first optional option group whose English name contains "meal" | `CartController::add()`, `resources/views/website/sections/combos.blade.php` |
| Ingredients / recipes | EXISTS (inventory) | `ingredients`, `recipe_lines`, `stock_levels`, `stock_movements` | `IngredientResource`, `RecipeResource` |
| Allergens | PARTIAL | `allergens`, `allergen_menu_item`; shown as website tags and given to the concierge; **no back-office editor found** | `AiConciergeService::tags()`, `Catalog::tags()` |
| Dietary tags | PARTIAL | `dietary_tags`, `dietary_tag_menu_item`; same as allergens | |
| Item availability | EXISTS | `is_active`, `sold_out_until` (sold out until end of business day), `branch_menu_item` (`is_available`, `price_minor` per branch) | `PlaceOrder::price()` |
| Per-item / per-category schedules | SCHEMA ONLY | `menu_schedules` — relations defined, no logic reads them | `grep schedules app` |
| Translations | EXISTS | JSON columns via spatie/laravel-translatable | |
| Menu import | PARTIAL / UNKNOWN | `menu_imports` table; generic `DataTransfers` page exists | `app/Filament/Restaurant/Pages/DataTransfers.php` |

**Note:** `branch_menu_item.price_minor` (branch price override) is in the schema; `PlaceOrder::price()` uses `menu_items.price_minor` / variation price and does not read a branch override. Branch price overrides are therefore **not applied** at checkout.

---

## 6. Pricing and promotions

All amounts are integer minor units (`*_minor`) and are computed on the server.

| Element | Status | How | Evidence |
|---|---|---|---|
| Item price | EXISTS | `menu_items.price_minor` or `menu_item_variations.price_minor` | `PlaceOrder::price()` |
| Option prices | EXISTS | `addons.price_minor × qty` (capped by `max_quantity`) | `PlaceOrder::price()` |
| Discounts (manual, POS only) | EXISTS | `coupons.kind = manual`, needs `pos.discount.override` | `Pricing::discounts()`, `Pos::discounts()` |
| Vouchers / coupon codes | EXISTS | `coupons.kind = voucher` + `voucher_codes` (bulk) | `Pricing::voucher()` |
| Automatic promotions | EXISTS | `coupons.kind = promotion`, rules: weekdays, time window, products, categories, order types, min spend, max discount, usage limits | `Pricing::bestPromotion()`, `Pricing::apply()` |
| Stacking | Rule: one coupon per order (manual, else the better of voucher vs best promotion) + at most one loyalty reward | `Pricing` docblock |
| Loyalty rewards | EXISTS | `loyalty_gifts` → amount / percent / free dish | `Pricing::gift()` |
| Gift cards | EXISTS (payment, not discount) | `gift_cards`, `GiftCards::pay()` after order placement | `OnlineOrderPage::place()` |
| Taxes | EXISTS | `taxes` (rate, inclusive, order types); `TaxEngine::calculate($lines, $inclusive, 'line'|'order')`; snapshot in `order_taxes` and `order_items.tax_*` | `app/Support/Tax/TaxEngine.php` |
| Tips | EXISTS (website, if theme setting on; POS) | `OnlineOrderPage::tip()` 0–30 % | |
| Delivery fee | **MISSING** in logic | `orders.delivery_fee_minor` always `0` in `PlaceOrder` | |
| Service charge | **MISSING** in logic | `orders.service_fee_minor` always `0` | |
| Minimum order | PARTIAL | Only as a coupon rule (`coupons.min_order_minor`); `delivery_zones.min_order_minor` is unused | |
| Free-delivery coupon type | SCHEMA ONLY | `CouponType::FreeDelivery` returns 0 discount | `Pricing::apply()` |
| Total | EXISTS | `subtotal − discount (spread over lines) + tax (if exclusive) + tip` → `total_minor` | `PlaceOrder::handle()` |

---

## 7. Restaurant operations

| Feature | Status | Evidence |
|---|---|---|
| Branches (address, timezone, business-day cutoff, receipt header/footer) | EXISTS | `branches`, `BranchResource`, `BusinessDay` |
| Opening hours per branch | EXISTS (display) | `opening_hours`; `Support\Website\Hours::state()` shows "Open now · closes …"; **not checked when an order is placed** |
| Holiday / special hours | SCHEMA ONLY | `special_hours` table + relation only |
| Pause online ordering | SCHEMA ONLY | `branches.paused_until` not read |
| Accepts delivery / pickup / dine-in flags | SCHEMA ONLY | `branches.accepts_*` not read |
| Food availability | EXISTS | `is_active`, `sold_out_until`, branch limits |
| Delivery zones | SCHEMA ONLY | `delivery_zones` (radius / polygon, fee, min order, free-over, ETA) not read |
| Pickup | EXISTS | Default website order type (`OrderType::Pickup`) |
| Preparation time | PARTIAL | `menu_items.prep_minutes`, `branches.default_prep_minutes`; website shows a "ready in ~N min" text from the website setting `pickup_minutes`; `orders.estimated_ready_at` is never set |
| Scheduled orders | PARTIAL | POS "Pick-up" order type with a pickup time (`orders.scheduled_for`); not on the website |
| Tables, floors, zones, QR codes | EXISTS | `floors`, `dining_areas`, `dining_tables.qr_token`, `TableQr`, `/t/{token}` |
| Reservations + waitlist | EXISTS | `reservations`, `waitlist_entries`, `BookReservation`, `ReservationSettings` |
| Restaurant settings | EXISTS | `Pages\Settings`, `Localization`, `NotificationSettings`, `ReservationSettings`, `WebsiteSettings` |

---

## 8. Customers and authentication

| Feature | Status | Evidence |
|---|---|---|
| Customer model | EXISTS | `App\Models\Customer` (`name`, `email`, `phone`, `password`, `email_verified_at`, `accepts_marketing`, `is_blocked`, `notes`, `orders_count`, `total_spent_minor`, `points_balance`, `lifetime_points`, `loyalty_tier_id`, `last_order_at`) |
| Registration / login / reset / email verification | EXISTS | `CustomerAuthController`, `Actions\Customers\RegisterCustomer` |
| Guest checkout | EXISTS | Name (required for pickup) and phone; no account needed |
| Saved addresses | SCHEMA ONLY | `customer_addresses` + relation; no UI |
| Order history | EXISTS (verified email only) | `account.blade.php`: last 10 orders with status |
| Loyalty balance | EXISTS | account page; `Support\Growth\Loyalty` |
| Customer-to-restaurant link | One restaurant per customer row (`tenant_id`) | |
| Notes / preferences | PARTIAL | Staff notes (`customers.notes`), marketing consent; no stored taste preferences |
| Back-office customer management | EXISTS | `CustomerResource` (history, points, tier, notes), export |
| Customer API token | EXISTS | `POST /api/v1/customer/tokens`, `GET /api/v1/customer/me` |

---

## 9. Cart and order management (summary)

Full trace: [RESTAURANT_SAAS_ORDER_FLOW.md](RESTAURANT_SAAS_ORDER_FLOW.md).

- **Cart:** no database table. Session key `site.cart` (`SiteCart`) shared by website buttons (`/site/cart/*`) and `OnlineOrderPage`. Line: `item, name, variation, addons, quantity, unit`.
- **Final order creation:** `App\Actions\Orders\PlaceOrder::handle(Branch, OrderType, OrderChannel, array $lines, array $context): Order`.
- **Statuses** (`App\Enums\OrderStatus`): `awaiting_payment, new, accepted, preparing, ready, out_for_delivery, completed, cancelled`; changed by `ChangeOrderStatus::handle()`, history in `order_status_histories`.
- **Payment statuses** (`App\Enums\PaymentStatus`): `pending, authorized, paid, failed, canceled, partially_refunded, refunded`.
- **Numbers:** `orders.number` (per tenant, `max+1` under lock), `daily_number` (`OrderNumbers::next($branch)` on `order_counters`), `reference` (prefix + random, unique per tenant).
- **Special instructions:** order-level `notes` (website, POS); line-level `notes` accepted by `PlaceOrder` (POS), not offered on the website form.
- **Notifications:** staff in-app/push via `NotificationHub::send(..., 'orders.new_online', ...)`; **no customer notification** on status changes.
- **Cancellation / refunds:** back office `OrderResource` actions `advance`, `pay`, `refund`, `cancel`; refunds in `order_refunds` with reason codes.

---

## 10. Payment system

| Capability | Status | Evidence |
|---|---|---|
| Cash / card terminal / gift card at POS | EXISTS | `TakePayment::METHODS = ['cash','card','gift_card','online']` |
| Split bill, split by item, change | EXISTS | `TakePayment::pay(..., $items)` |
| Pay at counter for website/table orders | EXISTS (the only website option) | `online-order-page.blade.php`: "Pay at the counter or when we bring the bill" |
| Gift card as payment online | EXISTS | `GiftCards::pay($code, $order)` |
| Cash on delivery | MISSING for website (no website delivery) | |
| Online card payment for food orders | **MISSING** | `TakePayment` records `'online'` as Stripe but no checkout/intent/capture flow exists for customers |
| Authorisation / capture | MISSING (`PaymentStatus::Authorized` unused) | |
| Food-order payment webhooks | MISSING | Only `webhooks/billing/{stripe|paypal}` (subscriptions) and `webhooks/delivery/{integration}` |
| Refunds | EXISTS (recorded; full/partial with reason; stock put back on full refund if setting on) | `TakePayment::refund`, `OrderRefunded` |
| Platform subscription payments | EXISTS (Stripe, PayPal, webhooks, invoices, dunning) | `app/Billing/*`, `ProcessBillingWebhook` |

---

## 11. Restaurant admin (Filament panel `/manage/{restaurant}`)

| Area | Screens (resource / page classes) |
|---|---|
| Dashboard | `Pages\Hub` (17 widgets in `HubWidgets`, per-user layout, branch/date filters), `GettingStarted` |
| Point of sale | `Pages\Pos`, `CustomerDisplay`, `RegisterResource`, `PosSessionResource`, `CashMovementResource`, `DailyFinances` |
| Kitchen | `Pages\Kds` (polls 5 s) |
| Orders and payments | `OrderResource` (open, advance, pay, refund, cancel), `PaymentResource`, `ReasonResource` |
| Menu and catalog | `MenuResource`, `OnlineMenuResource` (QR, table tent), `CategoryResource`, `ProductResource`, `OptionGroupResource`, `TaxResource` |
| Floors and tables | `FloorResource`, `ZoneResource` (dining areas), `TableResource`, `TableMergeResource`, `TableBlockResource` |
| Reservations | `ReservationResource`, `WaitlistResource`, `ReservationAnalytics`, `ReservationSettings` |
| Inventory | `UnitResource`, `IngredientResource`, `RecipeResource`, `StockMovementResource`, `StockTransferResource`, `SupplierResource`, `PurchaseResource`, `InventoryOverview` |
| Customers and growth | `CustomerResource`, `DiscountResource`, `VoucherResource`, `PromotionResource`, Loyalty (`Program`, `Tier`, `Reward`, `Promotion`, `Gift`, `Transaction`), Gift cards (`GiftCard`, `Batch`, `Transaction`, `GiftCardAnalytics`) |
| Delivery | `DeliveryApps` (Uber Eats integration, encrypted credentials) |
| Website | `WebsiteAppearance`, `WebsiteSections`, `WebsiteSettings`, pages, posts, FAQ, gallery, testimonials, team, hero slides, promo banners, subscribers, contact messages |
| Reports | `SalesReports`, `PosReports`, `GiftCardReports`, `InventoryReports`, `LoyaltyReports`, `ReservationReports` — 50 report definitions in `app/Support/Reports/*`, CSV/XLSX export |
| Administration | `StaffResource`, `TeamMemberResource`, `Roles`, `Settings`, `Localization`, `NotificationSettings`, `PrinterResource`, `PrintAgentResource`, `PrintJobResource`, `Storage`, `Backups`, `DataTransfers`, `ActivityLog`, `SignInLog`, `Billing` |

### Platform admin (`/admin`)

Restaurants (`TenantResource`: approve, reject, suspend, impersonate), plans and plan features, subscriptions, payments and invoices, platform coupons, payment gateways, landing CMS (sections, FAQ, testimonials, blog, pages), announcements, email templates, sent emails, webhook events, contact requests, admins and roles, permissions, audit log, system health, reports, settings.

---

## 12. Database and API mapping

See [RESTAURANT_SAAS_DATABASE_MAP.md](RESTAURANT_SAAS_DATABASE_MAP.md) and [RESTAURANT_SAAS_API_MAP.md](RESTAURANT_SAAS_API_MAP.md).

---

## 13. Reusable services

| Need | Class::method | Notes |
|---|---|---|
| Tenant identification | `App\Support\Tenancy\HostResolver::resolve(string $host): ?Tenant`, `isCentral()`, `isPlatformHost()` | |
| Restaurant lookup / run code as a restaurant | `Tenant::run(fn)` (stancl), `tenant()` | |
| Menu retrieval (online) | `App\Models\Menu::openAt(Branch, 'online'|'pos', ?$at)`; `App\Support\Website\Catalog::items()/categories()/featured()/filtered()` | Respects menu hours and branch assignment |
| Food search | `OnlineOrderPage::items()` (`search_name LIKE`), `Catalog::filtered($filters)` | Simple substring search; no full-text or semantic search |
| Price calculation | `PlaceOrder::price()` (private), `SiteCart::add()` (unit price), `Pricing::discounts()` | **The authoritative price is only computed inside `PlaceOrder`.** No public "quote" method exists |
| Availability | `MenuItem::sold_out_until`, `is_active`, branch pivot; `Menu::openAt()` | Opening hours not enforced at order time |
| Opening hours display | `App\Support\Website\Hours::state(Branch)` | |
| Cart | `App\Support\Website\SiteCart` (`lines`, `add`, `addAddon`, `setQuantity`, `decrement`, `total`, `needsChoice`) | Session-based |
| Customers | `Actions\Customers\RegisterCustomer`, `Customer` model | |
| Delivery calculation | **MISSING** | |
| Coupon validation | `App\Support\Growth\Pricing::discounts()` (throws `ValidationException` with a reason) | |
| Order creation | `App\Actions\Orders\PlaceOrder::handle()`, `addItems()` | Idempotent by `idempotency_key` |
| Status changes | `App\Actions\Orders\ChangeOrderStatus::handle()` | Validates allowed transitions (`OrderStatus::canBecome`) |
| Payments | `App\Actions\Orders\TakePayment::pay()`, `refund()`, `paid()` | |
| Gift cards / loyalty | `App\Support\Growth\GiftCards`, `App\Support\Growth\Loyalty` | |
| Taxes | `App\Support\Tax\TaxEngine::calculate()` | |
| Numbers | `App\Support\Orders\OrderNumbers::next()`, `reference()` | |
| Notifications | `App\Support\Notifications\NotificationHub::send(users, event, title, body)`, `via()`, `text()` | Staff-facing; `text()` sends SMS (used by waitlist) |
| Printing | `App\Support\Printing\Printing::kitchen()` | |
| AI menu recommendation | `App\Support\Website\AiConciergeService::ask(string)` | Single turn, no memory |

---

## Unverified / unknown items

- Production hosting, TLS automation for custom domains, and scaling setup.
- Whether the live Uber Eats driver has been exercised against the real Uber API (code exists; only the fake driver can be run locally).
- Actual plan names, prices and which modules each plan includes in production (stored in the database, not code).
- Load/performance characteristics; no load tests found.
