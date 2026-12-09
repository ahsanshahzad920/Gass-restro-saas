# Restaurant SaaS — Order Flow

**Source:** `app/Livewire/Site/OnlineOrderPage.php`, `app/Support/Website/SiteCart.php`, `app/Http/Controllers/Site/CartController.php`, `app/Actions/Orders/PlaceOrder.php`, `ChangeOrderStatus.php`, `TakePayment.php`, `app/Support/Growth/Pricing.php`, listeners in `app/Providers/AppServiceProvider.php`. Audited 7 December 2026.

![Order flow](assets/diagram-order-flow.svg)

## 1. Channels into the single order action

| Channel | Entry | Order type | `orders.channel` |
|---|---|---|---|
| Restaurant website / online menu | `OnlineOrderPage::place()` at `/order` or `/menu/{slug}` | `pickup` | `website` |
| Table QR code | `/t/{token}` (`TableMenuController`) → `OnlineOrderPage` with `?table=` → `place()` | `dine_in` | `table_qr` |
| Staff POS | `App\Filament\Restaurant\Pages\Pos` | `dine_in`, `pickup` (takeaway), `delivery`, `collection` (pick-up with time) | `pos` |
| Uber Eats | `POST /webhooks/delivery/{integration}` → `DeliveryWebhookController` → `Aggregators::receive()` | `delivery` | `api` |

All four call **`App\Actions\Orders\PlaceOrder::handle(Branch $branch, OrderType $type, OrderChannel $channel, array $lines, array $context): Order`**.

## 2. Website flow, step by step

### Step 1 — Restaurant website
`GET /` on the restaurant host → `WebsiteController::home()` behind `ServeWebsite`. The host picks the restaurant (see the architecture audit, §4). If the website is not published, the visitor is redirected to the default online menu (`online_menus.is_default`) or `/order`.

### Step 2 — Menu
- Themed pages (`/menu`) render `Support\Website\Catalog` (categories, featured, specials, tags, badges).
- The ordering page `OnlineOrderPage`:
  - `branch()` = the table's branch, else the branch with `is_default = true`;
  - `categories()` = `Menu::openAt($branch, 'online')` (active online menus assigned to the branch whose `menu_hours` cover "now" in the branch timezone; limited to one menu when opened at `/menu/{slug}`);
  - `items()` = active `menu_items` in those categories, filtered by `?cat=` and by `?q=` (substring on `search_name`), and by branch assignment.
- Sold-out items (`sold_out_until` in the future) show a "Sold out" pill instead of "Add".

### Step 3 — Food selection and customisation
- `add($itemId)`: if the item has option groups or active sizes, an options panel opens (`editingItem`, default size pre-selected); otherwise it is added straight away.
- `confirmItem()`: checks each option group's `min_select`/`max_select`, then `push()` adds a line with a display `unit` price (`variation or item price + selected addon prices`).
- From themed pages, `POST /site/cart` (`CartController::add`) adds to the same session cart; if required choices are missing it answers `409 {choose: url}` so the page opens the options.

### Step 4 — Cart
- Stored in the session under `site.cart` by `SiteCart::put()` on every Livewire `dehydrate()`. **No cart table.**
- Line shape: `{item, name, variation, addons: {addon_id: 1}, quantity, unit}`.
- Extras: "make it a meal" upsell (`CartController::add` returns the first active option from an optional group named "…meal…"), `POST /site/cart/{line}/addon`, quantity stepper `POST /site/cart/set`, "order your usual again" `POST /site/cart/reorder` (cookie `site_usual`, last 10 item ids, re-priced at today's prices).

### Step 5 — Checkout
Fields on `OnlineOrderPage`: `name` (required for pickup, optional at a table), `phone`, `notes` (≤ 200), `code` (voucher **or** gift card), `tipPercent` (if the website setting allows tips; 0–30 %).
- Discounts shown: `discounts()` → `Pricing::discounts($branch, $type, $basket, $customer, $voucher)` when the `growth` module is on.
- Rate limit: 6 orders per 10 minutes per restaurant and IP (`RateLimiter`, key `online-order:{tenant}:{ip}`).

### Step 6 — Payment
- **No online payment step.** The page text for tables is "Pay at the counter or when we bring the bill"; pickup orders are paid on collection.
- A **gift card code** is charged after the order is created: `GiftCards::pay($code, $order)` → `TakePayment` with method `gift_card`.

### Step 7 — Order creation (`PlaceOrder::handle`)
1. **Idempotency:** website uses `idempotency_key = 'web-' + UUID`; an existing order with the same key is returned.
2. Reject empty orders.
3. **`price()` per line** (server-side, ignores browser prices): item exists and `is_active`; not sold out; allowed at the branch; quantity clamped 1–99; size must belong to the item and be active; for each option group the count must be within `min_select..max_select`; option quantity capped by `max_quantity`; options that do not belong to the item are rejected; line total = `(unit + options) × qty`; tax = the item's active tax.
4. **Discounts:** sum of positive discount amounts, capped at subtotal, spread over lines in proportion (`allocateDiscount()`, remainder cents to largest lines).
5. **Tax:** `TaxEngine::calculate()` with `taxes.inclusive` and `taxes.rounding` settings.
6. **Transaction:** `number = max(number) + 1` under `lockForUpdate`; `daily_number = OrderNumbers::next($branch)`; `business_date = BusinessDay::of($branch)`; `reference = OrderNumbers::reference(prefix)`; insert `orders`, `order_items`, `order_item_addons`, `order_taxes`; `recordRedemptions()` (`coupon_redemptions`, `coupons.used_count`, `voucher_codes.used_count`, loyalty gift → used); first `order_status_histories` row (`null → new`).
7. **After commit:** `OrderPlaced` event (broadcast on `tenant.{t}.branch.{b}.orders`).

After `handle()` returns, `OnlineOrderPage::place()`:
- marks the table `occupied` (table orders);
- charges a gift card if one was entered;
- notifies staff with `orders.viewAny` via `NotificationHub::send(..., 'orders.new_online', ...)` (in-app / configured channels);
- stores the "usual" cookie for 90 days;
- shows "Thank you! Your order number is {daily_number}" with the total, and empties the cart.

### Step 8 — Restaurant admin / kitchen
- `QueuePrintJobs` queues kitchen tickets (`Printing::kitchen`) for printers by category/station; the print agent pulls them via `GET /api/v1/print-agent/jobs`.
- **KDS** (`Pages\Kds`) polls every 5 s; staff start/mark items ready and bump tickets (`KitchenItemChanged`).
- **Orders** screen (`OrderResource`): actions `advance`, `pay`, `refund`, `cancel`.

## 3. Status lifecycle

`App\Enums\OrderStatus::nextStatuses()`:

| From | Allowed next |
|---|---|
| `awaiting_payment` | `new`, `cancelled` |
| `new` | `accepted`, `cancelled` |
| `accepted` | `preparing`, `cancelled` |
| `preparing` | `ready`, `cancelled` |
| `ready` | `completed`, `cancelled` (delivery: `out_for_delivery`) |
| `out_for_delivery` | `completed`, `cancelled` |
| `completed`, `cancelled` | — |

`ChangeOrderStatus::handle()` locks the order, refuses to complete an order with a partial balance due, records history, sets `accepted_at` / `completed_at` / `cancelled_at`, marks items ready, frees the table when the last open order on it closes, and dispatches `OrderStatusChanged` (+ `OrderCompleted` / `OrderCancelled`).

Reactions: `OrderCompleted` → stock deduction (`DeductStockOnCompletion`) and loyalty points (`RewardCompletedOrders` → `Loyalty::earn`); `OrderStatusChanged` → Uber Eats status push for aggregator orders.

## 4. Payment status

`pending` at creation → `TakePayment::pay()` → `paid` (or partly paid while balance remains) → `TakePayment::refund()` → `partially_refunded` / `refunded`. `authorized`, `failed`, `canceled` exist in the enum but no customer gateway flow produces them.

## 5. Notifications

| Who | When | Channel | Status |
|---|---|---|---|
| Staff with `orders.viewAny` | Website / table order placed | `NotificationHub` (in-app, plus mail/SMS/WhatsApp/push if configured for that event) | EXISTS |
| Kitchen | Order placed / round added | KDS + printer | EXISTS |
| Customer | Order placed | On-screen confirmation only | PARTIAL |
| Customer | Status changes (accepted, ready, …) | — | **MISSING** |

## 6. Cancellation and refunds

- Cancel: `OrderResource` action `cancel` → `ChangeOrderStatus` (`cancel_reason`), allowed from any non-final status.
- Refund: `OrderResource` action `refund` → `TakePayment::refund(OrderPayment, amount, reason, reasonId, by)`; full or partial; `OrderRefunded` event; stock is put back after a full refund when the inventory setting is on.
- Customers cannot cancel from the website (no customer-side cancel route).

## 7. Gaps in the website order flow

| Gap | Evidence |
|---|---|
| Website delivery orders | `OnlineOrderPage` only uses `Pickup` / `DineIn`; delivery mode on the site links to Uber Eats / DoorDash (`partials/order-mode.blade.php`) |
| Delivery fee, zones, address | `delivery_fee_minor` hard-coded 0; `delivery_zones`, `customer_addresses` unused |
| Opening hours at checkout | `PlaceOrder` does not check `opening_hours`, `special_hours` or `branches.paused_until`; only menu hours limit what is shown |
| Online payment | No customer gateway flow (`tenant_gateways` unused) |
| Scheduled website orders | `scheduled_for` only set by POS |
| Line-level special instructions on the website | Supported by `PlaceOrder` (`notes` per line) but not exposed on the website form |
| Order tracking page / customer updates | Not present |
| Branch-specific price | `branch_menu_item.price_minor` not applied |
