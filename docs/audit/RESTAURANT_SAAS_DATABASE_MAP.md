# Restaurant SaaS — Database Map

**Source:** the live local MySQL schema (`information_schema`, read-only) and migrations in `database/migrations` (48 files), 7 December 2026. A generated full ERD of every table already exists in [`docs/ERD.md`](../ERD.md) (`php artisan` command `App\Console\Commands\GenerateErd`). This document focuses on the tables that matter for ordering, menus, customers and multi-tenancy.

## Conventions

- **Engine:** MySQL 8.0, one database for all restaurants.
- **151 tables** locally (including framework tables such as `jobs`, `cache`, `sessions`); **112 carry `tenant_id`** (restaurant-owned, including permission pivots). The list of tenant tables is kept in `tools/PHPStan/tenant-tables.neon` and checked by a test.
- **Primary keys:** `id` BIGINT UNSIGNED auto-increment. Public identifiers: `ulid` CHAR(26) on tenants, branches, customers, menu items, orders, payments.
- **Tenant key:** every referencable tenant table has a unique `(tenant_id, id)` index named `<table>_tenant_key`; child tables reference it with a **composite** foreign key `(tenant_id, parent_id)` (`App\Support\Database\TenantSchema::belongsTo()`), so a row can never point at another restaurant's row.
- **Money:** `*_minor` BIGINT UNSIGNED (cents / paisa). Currency on `tenants.currency_code` and copied to `orders.currency_code`.
- **Translations:** user-facing names/descriptions are JSON (`{"en": "...", "ur": "..."}`).
- **Soft deletes:** `deleted_at` on catalog, branches, customers, coupons, taxes, tenants.

`T` in the tables below = has `tenant_id`.

---

## 1. Platform and tenancy

| Table | T | Important columns | Keys / relationships |
|---|---|---|---|
| `tenants` | — | `ulid`, `name`, `slug` (subdomain), `owner_id`, `status` (`pending, pending_review, active, rejected, suspended, closed`), `currency_code`, `locale`, `timezone`, `country_code`, `cuisine`, `is_demo`, `is_test`, `require_staff_two_factor`, `onboarding_step`, `went_live_at`, `approved_at`, `suspended_at`, `data` json | PK `id`; `owner_id` → `users` |
| `domains` | T | `domain`, `type`, `is_primary`, `verification_token`, `dns_status`, `ssl_status`, `verified_at`, `verified_domain` | FK `tenant_id` → `tenants`; UNIQUE `(tenant_id, domain)`, UNIQUE `verified_domain` (a verified host belongs to one restaurant only), UNIQUE `primary_guard` |
| `users` | — | `ulid`, `name`, `email`, `phone`, `password`, 2FA columns, `session_version`, `locale`, `timezone`, `last_login_at`, `deactivated_at`, `locked_until` | Staff and platform team (one login, many restaurants) |
| `memberships` | T | `user_id`, `branch_id`, `status` (`invited, active, suspended`), `pos_pin` (hash), `pos_pin_attempts`, `pos_pin_locked_until` | FK `user_id` → `users`; `(tenant_id, branch_id)` → `branches` |
| `branch_membership` | T | branch access pivot | |
| `roles`, `model_has_roles`, `model_has_permissions`, `permissions`, `role_has_permissions` | T (team) | spatie/permission with `tenant_id` as team; platform team = 0 | |
| `tenant_modules` | T | `module`, `is_enabled` | Restaurant toggle per module |
| `tenant_settings` | T | `branch_id` (nullable), `key`, `value` json | Typed settings per restaurant/branch |
| `tenant_sites` | T | `theme_key`, `branding`, `theme`, `settings`, `sections`, `hero`, `seo`, `social_links`, `locales`, `ordering`, `receipt` (all json), `is_published`, `content_version` | One website per restaurant |
| `plans`, `plan_prices`, `plan_features` | — | plan `key`, `limits` json, `features` json, `trial_days` | Platform catalogue |
| `subscriptions` | T | `plan_id`, `plan_price_id`, `status`, `interval`, `amount_minor`, `gateway`, `gateway_subscription_id`, `trial_ends_at`, `current_period_ends_at`, `grace_ends_at` | Restaurant's SaaS subscription |
| `subscription_payments`, `invoices`, `invoice_items` | T | | Subscription billing records |
| `webhook_events` | T? (nullable) | `scope`, `gateway`, `event_id`, `event_type`, `status`, `payload` json | Idempotent webhook log |
| `usage_counters` | T | per-metric usage for plan limits | |

## 2. Branches, hours and delivery

| Table | T | Important columns | Notes |
|---|---|---|---|
| `branches` | T | `ulid`, `name`, `slug`, `is_default`, `is_active`, `timezone`, `business_day_cutoff`, `tax_number`, `receipt_header/footer`, address fields, `latitude/longitude`, `accepts_delivery/pickup/dine_in/reservations`, `default_prep_minutes`, `paused_until` | `accepts_*` and `paused_until` are **not read** by application code |
| `opening_hours` | T | `branch_id`, `service`, `weekday`, `opens_at`, `closes_at` | Displayed by `Support\Website\Hours` |
| `special_hours` | T | `branch_id`, `date`, `is_closed`, `opens_at`, `closes_at`, `note` | **Schema only** |
| `delivery_zones` | T | `branch_id`, `name`, `type` (`radius`/`polygon`), `radius_meters`, `polygon` json, bounding box, `fee_minor`, `min_order_minor`, `free_over_minor`, `eta_minutes`, `priority` | **Schema only**; FK `(tenant_id, branch_id)` → `branches` |
| `integrations` | T | `branch_id`, `provider` (`uber_eats`), `driver` (`live`/`fake`), `is_enabled`, `config` (encrypted), `menu_synced_at` | Delivery apps |

## 3. Menu and catalog

```
menus ──< menu_category_menu >── menu_categories ──< menu_items ──< menu_item_variations
  │                                                     │  ├──< addon_group_menu_item >── addon_groups ──< addons
  ├──< menu_hours                                       │  ├──< branch_menu_item >── branches
  ├──< branch_menu >── branches                         │  ├──< allergen_menu_item >── allergens (global)
  └──< online_menus (slug, QR)                          │  ├──< dietary_tag_menu_item >── dietary_tags (global)
                                                        │  ├──< recipe_lines >── ingredients
                                                        │  └── tax_id → taxes
```

| Table | T | Important columns | Keys |
|---|---|---|---|
| `menus` | T | `name` json, `description` json, `is_online`, `is_pos`, `is_active`, `sort` | |
| `menu_hours` | T | `menu_id`, `weekdays` json, `starts_at`, `ends_at` | Used by `Menu::openAt()` |
| `menu_category_menu` | T | `menu_id`, `menu_category_id`, `sort` | composite FKs to `menus`, `menu_categories` |
| `menu_categories` | T | `ulid`, `name` json, `description` json, `slug`, `is_active`, `sort` | |
| `menu_items` | T | `ulid`, `menu_category_id`, `tax_id`, `name`/`description` json, `search_name`, `slug`, `sku`, `price_minor`, `compare_at_minor`, `cost_minor`, `prep_minutes`, `calories`, `spice_level`, `is_veg`, `is_halal`, `serves`, `contains_note`, `model_glb`, `kitchen_station`, `is_active`, `is_featured`, `is_set_meal`, `sold_out_until`, `stock`, `sort` | UNIQUE `(tenant_id, slug)`, `(tenant_id, sku)`, `ulid`; FKs `(tenant_id, menu_category_id)`, `(tenant_id, tax_id)` |
| `menu_item_variations` | T | `menu_item_id`, `name` json, `sku`, `price_minor`, `is_default`, `is_active`, `sort` | Sizes |
| `addon_groups` | T | `name` json, `internal_name`, `min_select`, `max_select`, `is_active` | "Option groups" in the UI |
| `addons` | T | `addon_group_id`, `name` json, `price_minor`, `max_quantity`, `is_active`, `sort` | Options / extras / toppings |
| `addon_group_menu_item` | T | `menu_item_id`, `addon_group_id`, `sort` | PK `(menu_item_id, addon_group_id)` |
| `branch_menu_item` | T | `branch_id`, `menu_item_id`, `is_available`, `price_minor` | Branch limit is enforced; branch `price_minor` is **not** used by `PlaceOrder` |
| `menu_schedules` | T | `menu_category_id` / `menu_item_id`, `weekdays`, `starts_at`, `ends_at`, `starts_on`, `ends_on` | **Schema only** |
| `allergens`, `dietary_tags` | — | `key`, `name` json, `icon`, `sort` | Global lists; pivots are tenant-owned |
| `online_menus` | T | `menu_id`, `name`, `slug`, `is_active`, `is_default` | `/menu/{slug}` and table QR landing |
| `taxes` | T | `name`, `rate` decimal(7,4), `is_inclusive`, `is_default`, `order_types` json, `is_active` | |
| `reviews` | T | `customer_id`, `order_id`, `menu_item_id`, `author_name`, `rating`, `body`, `reply`, `status` | **Schema only** (website reviews section uses `site_blocks` testimonials) |

## 4. Orders and payments

```
orders ──< order_items ──< order_item_addons
  ├──< order_taxes
  ├──< order_payments ──< order_refunds
  ├──< order_status_histories
  ├──< coupon_redemptions
  └──< print_jobs
```

### `orders` (T, 52 columns)

| Group | Columns |
|---|---|
| Identity | `id`, `ulid`, `number` (per restaurant), `daily_number` (per branch per business day), `business_date`, `reference` (e.g. `ORD-…`), `idempotency_key`, `external_source`, `external_id` |
| Links | `tenant_id`, `branch_id`, `customer_id`, `dining_table_id`, `delivery_zone_id` (unused), `coupon_id`, `pos_session_id`, `created_by_id`, `waiter_id` |
| Kind | `type` (`delivery, pickup, dine_in, collection`), `channel` (`website, table_qr, pos, api`), `status`, `payment_status`, `payment_gateway` |
| Customer snapshot | `customer_name`, `customer_email`, `customer_phone`, `delivery_address` json (unused), `delivery_latitude/longitude` (unused), `table_name`, `coupon_code` |
| Money | `currency_code`, `subtotal_minor`, `discount_minor`, `tax_minor` (added), `tax_included_minor` (inside prices), `delivery_fee_minor` (always 0), `service_fee_minor` (always 0), `tip_minor`, `total_minor`, `refunded_minor` |
| Times | `scheduled_for`, `estimated_ready_at` (unused), `placed_at`, `accepted_at`, `completed_at`, `cancelled_at`, `cancel_reason`, `notes`, `locale` |

Unique: `(tenant_id, number)`, `(tenant_id, reference)`, `(tenant_id, idempotency_key)`, `(tenant_id, external_source, external_id)`, `ulid`, `(tenant_id, id)`.
Foreign keys (composite with `tenant_id`): `branches`, `customers`, `dining_tables`, `delivery_zones`, `coupons`, `pos_sessions`; plain: `created_by_id`, `waiter_id` → `users`.
A database check `orders_total` keeps the total consistent (see comment in `PlaceOrder::handle()`).

### Order children

| Table | Important columns | Notes |
|---|---|---|
| `order_items` | `order_id`, `batch` (kitchen round), `menu_item_id`, `menu_item_variation_id`, snapshot `name`, `variation_name`, `category_name`, `kitchen_station`, `kitchen_status`, `started_at`, `prepared_at`, `quantity`, `unit_price_minor`, `addons_minor`, `discount_minor`, `tax_rate`, `tax_id`, `tax_minor`, `total_minor`, `notes` | Snapshot so later menu changes never alter history |
| `order_item_addons` | `order_item_id`, `addon_id`, `group_name`, `name`, `quantity`, `price_minor` | |
| `order_taxes` | `order_id`, `name`, `rate`, `is_inclusive`, `taxable_minor`, `amount_minor` | Per-order tax breakdown |
| `order_payments` | `ulid`, `order_id`, `gateway` (`offline`, `stripe`, …), `gateway_reference`, `method` (`cash, card, gift_card, online`), `status`, `currency_code`, `amount_minor`, `tendered_minor`, `failure_reason`, `meta` json, `paid_at` | Idempotent by `gateway_reference` |
| `order_refunds` | `order_payment_id`, `user_id`, `gateway_reference`, `status`, `amount_minor`, `reason`, `reason_id` | |
| `order_status_histories` | `order_id`, `user_id`, `from_status`, `to_status`, `note` | Every transition |
| `order_counters` | `branch_id`, `business_date`, `last_number` | Row-locked counter for `daily_number` |
| `coupon_redemptions` | `coupon_id`, `order_id`, `customer_id`, `discount_minor` | |
| `print_jobs` | `printer_id`, `kind` (kitchen/receipt), `order_id`, `content`, `status`, `attempts` | |

**Cart tables:** none. The cart lives in the session (`site.cart`).

## 5. Customers and growth

| Table | T | Important columns | Notes |
|---|---|---|---|
| `customers` | T | `ulid`, `name`, `email`, `account_email`, `phone`, `password`, `email_verified_at`, `locale`, `accepts_marketing`, `is_blocked`, `notes`, `orders_count`, `total_spent_minor`, `points_balance`, `lifetime_points`, `loyalty_tier_id`, `last_order_at` | UNIQUE `(tenant_id, account_email)`; a customer belongs to one restaurant |
| `customer_addresses` | T | `customer_id`, `label`, `line1`, `line2`, `city`, `region`, `postal_code`, `country_code`, `latitude`, `longitude`, `instructions`, `is_default` | **Schema only** |
| `customer_password_reset_tokens` | T | | |
| `coupons` | T | `kind` (`manual`, `voucher`, `promotion`), `code`, `name`, `type` (`percentage`, `fixed_amount`, `free_delivery`), `percent`, `amount_minor`, `max_discount_minor`, `min_order_minor`, `order_types` json, `rules` json (weekdays, from/until, product_ids, category_ids), `max_uses`, `max_uses_per_customer`, `used_count`, `starts_at`, `ends_at`, `is_active` | UNIQUE `(tenant_id, code)` |
| `voucher_codes` | T | `coupon_id`, `code`, `used_count` | Bulk codes |
| `loyalty_programs`, `loyalty_tiers`, `loyalty_rewards`, `loyalty_promotions`, `loyalty_gifts`, `loyalty_transactions` | T | points per unit, expiry days, tier multipliers, rewards (amount/percent/free dish/voucher/tier upgrade), points ledger | |
| `gift_card_batches`, `gift_cards`, `gift_card_transactions` | T | `code`, `initial_minor`, `balance_minor`, `expires_on`, `status` | |
| `site_subscribers` | T | newsletter sign-ups from the restaurant website | |
| `contact_messages` | T | website contact form | |

## 6. Operations

| Area | Tables |
|---|---|
| Floors and tables | `floors`, `dining_areas` (zones), `dining_tables` (`qr_token`, `status`, `seats`, `shape`, `pos_x/pos_y`), `table_merges`, `table_blocks` |
| Reservations | `reservations` (`branch_id`, `customer_id`, `dining_table_id`, `status`, `party_size`, `starts_at`, `ends_at`), `waitlist_entries` |
| POS and cash | `registers`, `pos_sessions`, `cash_movements`, `day_closes`, `reasons` |
| Inventory | `units`, `ingredients`, `recipe_lines`, `stock_levels`, `stock_movements`, `stock_transfers`, `stock_transfer_lines`, `suppliers`, `purchases`, `purchase_lines` |
| Printing | `printers`, `print_agents` (token hash), `print_jobs` |
| Notifications | `notification_channels` (`channel`, `driver`, encrypted `config`), `notification_preferences`, `notifications` |
| Admin | `activity_log`, `auth_logs`, `data_exports`, `data_imports`, `dashboard_layouts`, `media` |
| Website content | `site_blocks`, `site_posts`, `site_post_categories`, `tenant_pages`, `gallery_images`, `testimonials` |

## 7. Relationship summary (core ordering)

```mermaid
erDiagram
  tenants ||--o{ branches : has
  tenants ||--o{ domains : "custom hosts"
  tenants ||--|| tenant_sites : website
  branches ||--o{ opening_hours : has
  menus }o--o{ menu_categories : contains
  menu_categories ||--o{ menu_items : has
  menu_items ||--o{ menu_item_variations : sizes
  menu_items }o--o{ addon_groups : options
  addon_groups ||--o{ addons : has
  customers ||--o{ orders : places
  branches ||--o{ orders : receives
  dining_tables ||--o{ orders : "table QR"
  orders ||--o{ order_items : has
  order_items ||--o{ order_item_addons : has
  orders ||--o{ order_taxes : has
  orders ||--o{ order_payments : paid_by
  order_payments ||--o{ order_refunds : refunded_by
  orders ||--o{ order_status_histories : history
  coupons ||--o{ coupon_redemptions : used_in
  orders ||--o{ coupon_redemptions : uses
```
