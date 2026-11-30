# Module architecture (Phase M)

## Principles

- Tenancy stays as built in Phases 1–2: one database, fail-closed `TenantScope`, composite `(tenant_id, id)` keys, the `tenancy.rawQuery` Larastan rule. Branch rows also carry `branch_id`, with a composite `(tenant_id, branch_id)` key to `branches`.
- We copy how the reference product works, never its text, icons, layout or brand.
- Money is integer minor units (`*_minor`), calculated on the server only.
- Modules talk through domain events, never by calling each other's classes.

## Layout

```
app/Modules/<Name>/
  module.php            manifest (array, cached)
  <Name>ServiceProvider.php
  Models/ Actions/ Events/ Listeners/ Policies/ Settings/
  Filament/ Livewire/ Reports/ Widgets/
  database/migrations/ database/seeders/
  tests/
```

Tables and models from Phase 1 stay in `app/Models` (core). A module adds new tables and extends core ones through its own migrations. Moving the core models would touch every Phase 1–3 test for no gain.

## Manifest

```php
return [
    'key' => 'inventory',
    'label' => 'Inventory',
    'area' => 'hub',                 // hub | reports | settings
    'group' => 'Inventory',
    'requires' => ['catalog', 'branches'],
    'feature' => 'module.inventory', // plan feature key
    'permissions' => ['ingredients' => 'crud', 'stock.adjust', 'stock.transfer'],
    'nav' => [...], 'settings' => [...], 'widgets' => [...], 'reports' => [...],
];
```

## ModuleRegistry

- Reads manifests (cached by `php artisan modules:cache`), sorts by `requires`, fails on cycles or missing modules.
- `enabledFor(Tenant)` = plan entitlement ∩ tenant toggle ∩ every dependency enabled.
- A disabled module:
  - registers no nav, widgets or reports for that tenant
  - routes answer 404 through the `module:<key>` middleware (added to Livewire persistent middleware)
  - queued jobs and listeners implement `ModuleAware` and are skipped by a job middleware and an event dispatcher wrapper
- Phase 5 billing only writes `plan_features`.

## Permissions

- spatie/permission with teams = `tenant_id` (already in place). Platform team stays 0.
- `permissions:sync` creates `<resource>.{viewAny,view,create,update,delete,restore,export,import}` for every `crud` entry, plus custom ones.
- Default roles per tenant: Owner, Manager, Cashier, Waiter, Kitchen, Inventory, Accountant. The Owner can create roles but never edit Owner.
- Branch access: `branch_user` pivot. An empty list means all branches, and only Owner and Manager may have that.
- POS PIN: 4–6 digits, hashed, unique per tenant, 5 tries then a 5 minute lock. A PIN switches the POS user, never the web session.

## Branch context

`CurrentBranch` is held in the session, checked against the user's branch access on every request, and passed to Livewire as a locked property. `BranchScope` applies to branch tables. "All branches" is read-only and only for the dashboard and reports.

## Shared services

| Service | Approach |
|---|---|
| Translations | JSON columns (already used), tenant content languages in settings, a language switcher on Filament forms |
| Taxes | `TaxEngine`: several taxes per product, inclusive or exclusive per tenant, rounding per line or per order, breakdown stored on `order_item_taxes` |
| Numbering | `order_counters (tenant_id, branch_id, date)` row locked with `SELECT … FOR UPDATE`. Reference `ORD-` + 10 Crockford base32 characters, unique |
| Activity log | spatie/activitylog (already in place) with before/after values. New `auth_logs` table for logins, failures, 2FA, IP and device |
| Media | spatie/medialibrary on a per-tenant path, Phase 3 focal editor, plan limit on total bytes, signed URLs |
| Export / import | Queued, `exports` and `imports` tables with history and a validation report. Downloads by signed, tenant-checked URL |
| Notifications | Drivers per tenant (mail, database, FCM, SMS, WhatsApp). Secrets in encrypted casts. Test-send button |
| Real-time | Reverb, private channels `tenant.{t}.branch.{b}.{topic}`, authorised against tenant and branch. Polling every 10 s when the socket drops |
| Printing | `printers`, `print_agents` (token hashed), `print_routes`, `print_jobs` with retry and reprint. The agent pulls jobs over HTTPS and sends ESC/POS to the printer |
| Settings | Typed settings per tenant and branch, schema from manifests, stored in the existing `settings` table |
| Widgets | Manifest widgets; per-user layout (shown, order) in `dashboard_layouts`; range, branch and "vs previous" filters |
| Reports | `Report` class: filters, query, columns, totals, chart, export. Heavy ones are queued and cached by filter hash |
| Reason codes | `reasons (type, label, active)` |
| Events | `OrderPlaced`, `OrderStatusChanged`, `OrderCompleted`, `PaymentCaptured`, `OrderRefunded`, `StockBelowReorder`, `ReservationCreated`, … Each carries `tenant_id` and restores tenancy in queued listeners |
| Backup | spatie/laravel-backup for the platform. A tenant data export is a queued zip of its tables as CSV |

## Isolation tests (every module)

A shared dataset `TwoTenants` and one test trait per surface: Filament resource pages, Livewire calls, routes, API, exports and imports, queued jobs, broadcast auth, media URLs and reports. Each module's tests must use it, and a test fails the build if a module's resource has no isolation test.

## ERD (new and changed tables)

```mermaid
erDiagram
  tenants ||--o{ branches : has
  branches ||--o{ registers : has
  registers ||--o{ pos_sessions : opens
  pos_sessions ||--o{ cash_movements : has
  branches ||--o{ floors : has
  floors ||--o{ dining_areas : "zones"
  dining_areas ||--o{ dining_tables : has
  dining_tables ||--o{ table_blocks : has
  branches ||--o{ stations : has
  stations ||--o{ printers : uses
  print_agents ||--o{ printers : drives
  printers ||--o{ print_jobs : queues
  menus ||--o{ menu_schedules : has
  menu_categories ||--o{ menu_items : has
  menu_items ||--o{ recipe_lines : has
  ingredients ||--o{ recipe_lines : in
  menu_items }o--o{ option_groups : has
  option_groups ||--o{ options : has
  orders ||--o{ order_items : has
  order_items ||--o{ order_item_taxes : has
  orders ||--o{ order_payments : has
  orders ||--o{ order_refunds : has
  order_items ||--o{ kitchen_tickets : routed
  ingredients ||--o{ stock_levels : "per branch"
  ingredients ||--o{ stock_movements : ledger
  suppliers ||--o{ purchase_orders : has
  purchase_orders ||--o{ purchase_lines : has
  stock_transfers ||--o{ stock_transfer_lines : has
  customers ||--o{ loyalty_transactions : earns
  loyalty_programs ||--o{ loyalty_tiers : has
  loyalty_programs ||--o{ loyalty_rewards : has
  customers ||--o{ loyalty_gifts : holds
  gift_card_batches ||--o{ gift_cards : issues
  gift_cards ||--o{ gift_card_transactions : has
  discounts ||--o{ voucher_codes : has
  reservations }o--|| dining_tables : at
  waitlist_entries }o--|| branches : at
```

Existing tables reused: `menu_items` (product), `menu_categories`, `addon_groups`/`addons` (become option groups/options), `coupons` (become discounts), `dining_areas` (zones), `dining_tables`, `pos_sessions`, `orders`, `order_*`, `reservations`, `taxes`, `customers`.

## M0 scope

M0 builds what every module needs from day one: manifests, the registry, plan entitlements and toggles, module middleware, permission sync, roles, branch access, the POS PIN, typed settings, reason codes, order numbering and the tax engine.

Each remaining shared service is built once, in the wave that first uses it, so it is designed against a real consumer:

| Service | Wave |
|---|---|
| Activity and auth logs, media limits, export and import | W1 |
| Notification hub | W1 (mail, in-app); W7 for SMS and WhatsApp |
| Printing, Reverb, payment terminals | W4 |
| Widget and report frameworks | W8 (the dashboard tile from Phase 3 stays until then) |
| Backup and tenant data export | W1 |

## Roles

Default roles have no team (`tenant_id` null), so every restaurant shares them and none can edit them. An Owner customises access by copying a default role into a role for that restaurant.

## M0 reference

| Need | Use |
|---|---|
| Add a module | `app/Modules/<Name>/module.php`, then `php artisan modules:sync` |
| Guard a route | `->middleware('module:<key>')` (404 when off) |
| Guard a queued job | `middleware()` returns `new SkipWhenModuleDisabled('<key>')` |
| React to an event | extend `ModuleListener` |
| Is it on? | `app(TenantModules::class)->enabled($tenant, '<key>')` |
| Sidebar | `ModuleNavigation::for('hub' \| 'reports' \| 'settings', $tenant, $user)` |
| Settings | `TenantSettings::get/set($key, ?$branch)`; schema in the manifest |
| Branches | `BranchAccess`, `CurrentBranch` |
| POS PIN | `PosPin::set/check/unlock` |
| Numbers | `OrderNumbers::next($branch, $date)`, `::reference()` |
| Tax | `TaxEngine::calculate($lines, $inclusive, 'line' \| 'order')` |

After every deploy run `composer deploy:after` (migrate, `modules:sync`, optimize). Creating a restaurant also runs the sync. Copied roles never receive new permissions automatically; the roles screen shows the Owner what is new since the role was last reviewed.

Branches with orders, sessions, bookings or stock are only deactivated (`RemoveBranch::HISTORY`). A business day ends at the branch cutoff (default 04:00) in the branch timezone (`BusinessDay`).

`tenant_settings.branch_id` uses RESTRICT, not CASCADE, because MySQL does not allow a cascading key on a column that a stored generated column reads. Deleting a branch must delete its settings first.

## W1: the back office

Filament panel `restaurant` at `/manage/{restaurant}`. Filament resolves the restaurant from the URL and checks `User::canAccessTenant`; `InitializeFilamentTenancy` then starts our tenancy, so the fail-closed scope, permission team and storage follow it. All panel middleware is persistent, so Livewire calls run it too. `SetPanelLocale` picks the person's language when the restaurant offers it, and Filament turns Urdu and Arabic right to left.

| Screen | Permission |
|---|---|
| Branches | `branches.*` |
| Staff (invite, import, roles and branches, PIN, unlock, suspend, sign out everywhere) | `staff.*`, `staff.pin.set`, `staff.pin.unlock`, `staff.sessions.revoke` |
| Roles | `roles.*` (Owner only by default) |
| Settings | `settings.edit` |
| Languages and region | `localization.edit` |
| Taxes | `taxes.*` |
| Sending (notifications) | `notifications.edit` |
| Activity log | `activity.view` |
| Sign-in log | `logins.view` |
| Storage | `media.view` |
| Exports and imports | `<table>.export`, `data.export` for the full copy |

In-app notifications carry `tenant_id` (`TenantDatabaseChannel`), and `User::notifications()` only returns the current restaurant's, so the bell never mixes restaurants. Exports are written to the private disk and downloaded through a signed link that also requires the person who asked to be signed in and still working there.

Run `php tools/lang-sync.php` after adding interface text. It adds English placeholders to `lang/ur.json` and `lang/ar.json`, and lists them in `lang/untranslated.json` for translators. A test fails when a key is missing.
