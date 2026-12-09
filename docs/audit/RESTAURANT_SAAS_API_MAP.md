# Restaurant SaaS — API and Route Map

**Source:** `bootstrap/app.php`, `routes/*.php`, Filament panel providers. Audited 7 December 2026. Hosts: **central** = the platform domain (`config('dinein.central_domain')`); **restaurant** = `{slug}.{central}` or a verified custom domain.

The application is mostly server-rendered (Blade, Livewire, Filament). There is **no REST API for menus, carts or orders**; the JSON endpoints are listed first.

## 1. JSON API (`/api/v1`)

| Method | Route | Host | Controller@method | Middleware | Purpose |
|---|---|---|---|---|---|
| POST | `/api/v1/auth/tokens` | central | `Api\V1\PlatformTokenController@store` | `central.api`, `throttle:login` | Issue a Sanctum token to a platform/staff user |
| GET | `/api/v1/me` | central | `Api\V1\PlatformTokenController@me` | `auth:api`, `account.active`, `abilities:platform` | Current user |
| DELETE | `/api/v1/auth/tokens/current` | central | `Api\V1\PlatformTokenController@destroy` | same | Revoke token |
| GET | `/api/v1/print-agent/jobs` | central | `Api\PrintAgentController@jobs` | `central.api` (bearer token checked in controller, SHA-256 hash) | Print agent pulls jobs for its printers |
| POST | `/api/v1/print-agent/jobs/{job}` | central | `Api\PrintAgentController@report` | same | Agent reports printed/failed |
| POST | `/api/v1/concierge` | restaurant | `Site\ConciergeController` (invokable) | `tenant.api`, `throttle:concierge` (20/hour per restaurant+IP) | "What should I eat?" recommendations (AI or rules); 404 unless the website and its `enable_ai` flag are on |
| POST | `/api/v1/customer/tokens` | restaurant | `Api\V1\CustomerTokenController@store` | `tenant.api`, `throttle:login` | Customer Sanctum token |
| GET | `/api/v1/customer/me` | restaurant | `Api\V1\CustomerTokenController@me` | `auth:api-customer`, `abilities:customer` | Current customer |
| DELETE | `/api/v1/customer/tokens/current` | restaurant | `Api\V1\CustomerTokenController@destroy` | same | Revoke |

## 2. Webhooks

| Method | Route | Host | Controller | Middleware | Purpose |
|---|---|---|---|---|---|
| POST | `/webhooks/delivery/{integration}` | central | `DeliveryWebhookController` | no CSRF, `throttle:120,1`; signature verified per integration (`AggregatorDriver::verify`), 404 if the delivery module is off | Uber Eats orders/status → `PlaceOrder` |
| POST | `/webhooks/billing/{gateway}` (`stripe`\|`paypal`) | central | `Billing\WebhookController` | no CSRF, `throttle:240,1`; verified per gateway; processed by `ProcessBillingWebhook` job | Platform subscription events |

## 3. Restaurant website routes (`routes/tenant.php`, group `tenant`, names `tenant.*`)

| Method | Route | Controller@method | Extra middleware | Purpose |
|---|---|---|---|---|
| GET | `/` | `Site\WebsiteController@home` | `ServeWebsite` | Home page (theme) |
| GET | `/menu` | `WebsiteController@menu` | `ServeWebsite` | Menu page |
| GET | `/about`, `/contact`, `/reservations`, `/gallery`, `/faq`, `/team`, `/blog`, `/blog/{slug}`, `/pages/{slug}` | `WebsiteController@…` | `ServeWebsite` | Content pages |
| GET | `/sitemap.xml`, `/robots.txt` | `Site\WebsiteSeoController@sitemap/robots` | | SEO |
| POST | `/site/reservations` | `Site\WebsiteFormController@reserve` | no CSRF, `throttle:10,1`, honeypot | Book a table |
| POST | `/site/contact` | `WebsiteFormController@contact` | same | Contact form |
| POST | `/site/newsletter` | `WebsiteFormController@subscribe` | same | Newsletter |
| POST | `/site/call-waiter` | `WebsiteFormController@callWaiter` | same | Call waiter from a table |
| POST | `/site/cart` | `Site\CartController@add` | no CSRF, `throttle:60,1` | Add item (JSON or redirect) |
| POST | `/site/cart/{line}/addon` | `CartController@addon` | same | Add upsell option to a line |
| POST | `/site/cart/reorder` | `CartController@reorder` | same | Re-add the "usual" |
| POST | `/site/cart/set` | `CartController@set` | same | Set quantity |
| GET | `/t/{token}` | `Site\TableMenuController` | `throttle:60,1` | Table QR landing |
| GET | `/order` | Livewire `Site\OnlineOrderPage` | | Menu, cart, checkout (Livewire actions `add`, `confirmItem`, `remove`, `place`) |
| GET | `/menu/{slug}` | Livewire `Site\OnlineOrderPage` | | One online menu |
| GET/POST | `/login`, `/register`, `/forgot-password`, `/reset-password/{token}`, `/reset-password` | `Site\CustomerAuthController@…` | `guest:customer`, throttles | Customer auth |
| GET | `/email/verify/{customer}/{hash}` | `CustomerAuthController@verify` | `signed:relative`, `throttle:6,1` | Verify email |
| GET | `/account` | `CustomerAuthController@account` | `auth:customer` | Orders, points, reservations |
| POST | `/email/verification-notification`, `/logout` | `CustomerAuthController@…` | `auth:customer` | |

## 4. Central web routes (`routes/central.php`, group `central`)

| Method | Route | Controller | Middleware | Purpose |
|---|---|---|---|---|
| GET | `/`, `/blog`, `/blog/{slug}`, `/p/{slug}` | `LandingController@…` | `MaintenanceWindows:landing` | SaaS marketing site |
| GET | `/signup` | view `landing.signup` (Livewire `Signup`) | | 3-step restaurant signup |
| POST | `/contact` | `ContactRequestController@store` | `throttle:5,60` | Sales contact |
| GET/POST | `/log-in` | `LoginController@finder/find` | `throttle:20,1` | "Find my restaurant" login |
| GET | `/admin/login` | `LoginController@platform` | | Platform login |
| GET/POST | `/login`, `/register`, `/forgot-password`, `/reset-password…`, `/two-factor-challenge` | Fortify controllers | `guest:web`, throttles | Staff auth |
| GET/POST | `/invitations/{invitation}` | `Account\InvitationController` | `signed`, `throttle:invitation` | Accept staff invite |
| GET/POST | `/platform/invite/{user}/{token}` | `PlatformAccountController` | `signed` | Accept platform invite |
| GET | `/platform/impersonate/{user}` | `PlatformAccountController@impersonate` | `auth:web`, `signed` | Platform impersonation |
| GET | `/account/security` + 2FA endpoints | `Account\SecurityController`, Fortify | `verified`, `password.confirm` | Security settings |
| GET | `/exports/{export}/download` | `Account\ExportDownloadController` | `signed` | Download an export |
| GET | `/dashboard` | `Panel\DashboardController@index` | `verified`, `two-factor` | Staff landing |
| GET/POST/PUT/DELETE | `/dashboard/{restaurant}/staff…`, `/dashboard/{restaurant}/domains…` | `Panel\StaffController`, `Panel\DomainController` | `restaurant`, `can:staff.manage` / `can:domains.manage` | Staff invites, custom domains |
| GET/POST | `/admin/tools/users…`, `/admin/tools/backups…` | `Admin\UserController`, `Admin\BackupController` | `can:platform.admin` (+ `password.confirm` for restore) | Platform tools |
| GET | `/billing/invoices/{invoice}` | `Billing\InvoiceController` | `signed` | Invoice PDF |
| GET | `/billing/return/{subscription}` | `Billing\CheckoutReturnController` | `auth:web` | Return from Stripe/PayPal |
| GET | `/website-themes/{theme}/preview` | `ThemePreviewController` | | Theme preview images |
| GET | `/internal/tls-check` | `TlsCheckController` | `central.edge` | On-demand TLS check for custom domains |
| GET | `/up` | framework health | | Health check |

## 5. Filament panels

| Panel | Path | Resolution | Contents |
|---|---|---|---|
| `restaurant` | `/manage/{restaurant}` | Filament tenant = restaurant slug; `User::canAccessTenant`; `InitializeFilamentTenancy` | 57 resources + 31 pages, including 6 report pages (see architecture audit §11) |
| `platform` | `/admin` | Platform permission team (0) | 18 resources + 8 pages |
| `styleguide` | internal | `EnsureStyleguideAccess` | Design system pages |

Filament resources expose CRUD through Livewire, not through a public REST API.

## 6. Broadcast channels (`routes/channels.php`)

| Channel | Authorised when |
|---|---|
| `tenant.{tenantId}.branch.{branchId}.orders` | The user has an **active** membership in that restaurant and branch access to that branch |

No broadcast server package (Reverb/Pusher) is installed (`BROADCAST_CONNECTION=log` in `.env.example`); screens poll.

## 7. Missing APIs relevant to an AI ordering agent

| Capability | Status |
|---|---|
| Menu read API (items, sizes, options, availability) | MISSING (data reachable through `Catalog` / `Menu::openAt` in PHP) |
| Price quote API (without creating an order) | MISSING (`PlaceOrder::price()` is private) |
| Cart API | PARTIAL (`/site/cart/*` session JSON endpoints; no read/list endpoint) |
| Draft order API | MISSING |
| Place order API | MISSING (only via Livewire or internal call to `PlaceOrder`) |
| Order status API for customers | MISSING |
