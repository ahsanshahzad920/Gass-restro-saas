# Module audit

How each module works, in our own words. UI: **F** = Filament, **L** = our own Livewire page. Tier: **S** Starter, **G** Growth, **P** Pro (placeholders until Phase 5).

| Module | Entities (key fields) | States | Custom permissions | Events | Needs | UI | Tier | Wave |
|---|---|---|---|---|---|---|---|---|
| branches | branch (name, address, timezone, phone, receipt footer, service charge %, tips on) | active, inactive | branch.switch | — | — | F | S | W1 |
| staff | user (status, pin_hash, branch access), role | invited, active, suspended | users.pin.reset, roles.manage | StaffInvited | branches | F | S | W1 |
| settings | setting (scope tenant/branch, key, typed value) | — | settings.manage | SettingChanged | — | F | S | W1 |
| localization | languages, default locale, timezone, formats, currency | — | — | — | settings | F | S | W1 |
| taxes | tax (name, rate bp, inclusive, active), product taxes | — | — | — | settings | F | S | W1 |
| media | media (tenant path, focal point, bytes) | — | media.manage | — | — | F | S | W1 |
| logs | activity (before/after), auth log (event, ip, device) | — | logs.view | — | — | F | S | W1 |
| catalog | category (parent, image, sort); product (name/desc i18n, sku, price, special price fixed/% with dates, prep minutes, new from/to, consumption source, active, soft delete) | active, inactive | — | ProductChanged | taxes, media | F | S | W2 |
| options | option template, option group (type select/radio/multiple/date/text/number, required, min, max), option (label, price, fixed/%) | — | — | — | catalog | F | S | W2 |
| menus | menu (name, branches, channels, schedule days/times) | active, scheduled, off | — | — | catalog | F | S | W2 |
| floors | floor, zone, table (shape, capacity, x/y/w/h, active), merge history, block | available, occupied, reserved, merged, blocked | tables.merge, tables.transfer | TableStatusChanged | branches | F + L editor | S | W3 |
| registers | register, session (float, counted, expected, variance), cash movement (in/out, reason) | open, closed | register.open, register.close, cash.move | RegisterOpened, RegisterClosed | branches | F | S | W3 |
| reasons | reason (type cancel/refund/void/discount/cash/stock, label) | active | — | — | — | F | S | W3 |
| orders | order (number, reference, type, channel, status, payment status, totals), lines with tax breakdown, status history, hold, split, merge, transfer | pending → confirmed → preparing → ready → served → completed; cancelled, refunded, merged | pos.order.cancel, pos.order.refund, pos.discount.override, orders.merge, orders.split | OrderPlaced, OrderStatusChanged, OrderCompleted, OrderCancelled | catalog, taxes, registers | F list + L | S | W4 |
| payments | payment (tender, amount, change, tip, gateway ref, idempotency key), refund (reason) | unpaid, partial, paid, refunded | — | PaymentCaptured, OrderRefunded | orders | — | S | W4 |
| pos | POS screen | — | pos.use | — | orders, payments, floors | L | S | W4 |
| kds | station, kitchen ticket (items ready x/y, bumped at) | new, preparing, ready, delayed, completed | kds.bump | TicketBumped | orders | L | G | W4 |
| customer-display | display pairing | — | — | — | pos | L | G | W4 |
| printing | printer, print agent, route, print job | queued, sent, failed, done | printers.manage, print.reprint | — | orders | F | G | W4 |
| daily-finance | day summary per branch, day close | open, closed | finance.close | DayClosed | payments, registers | F | G | W4 |
| inventory | ingredient (unit, cost, reorder level), unit conversions, stock level per branch, movement ledger, recipe lines (qty, loss %), production | — | stock.adjust, stock.transfer, purchases.receive | StockBelowReorder | catalog, orders | F | G | W5 |
| purchasing | supplier, purchase order, lines | draft, ordered, received, cancelled | — | PurchaseReceived | inventory | F | G | W5 |
| transfers | transfer, lines | draft, sent, received | — | — | inventory | F | P | W5 |
| customers | customer profile (exists) + history | — | — | — | — | F | S | W6 |
| discounts | discount (rules: order types, days, categories, products; %/fixed, max, min/max spend, dates, usage and per-customer limits), voucher codes (bulk) | active, scheduled, expired | — | DiscountApplied | orders | F | G | W6 |
| loyalty | program, tier, reward, promotion, gift, points ledger | gift: unused, used, expired | loyalty.adjust | PointsEarned, PointsRedeemed | customers, orders | F | P | W6 |
| gift-cards | card (code, balance, expiry), batch, transactions, liability | active, used, expired, void | giftcards.issue | — | payments | F | P | W6 |
| reservations | reservation (party, time, table, notes), waitlist entry (quoted wait), table block | requested, confirmed, seated, completed, cancelled, no-show; waiting, notified, seated, left | — | ReservationCreated, WaitlistNotified | floors | F + L | G | W7 |
| online-menu | per branch and table QR settings, QR codes | — | — | — | menus, orders | F + public | G | W7 |
| aggregators | `AggregatorInterface`; Uber Eats adapter (webhook intake, menu sync, status sync) | — | aggregators.manage | — | orders, menus | F | P | W7 |
| dashboard | widgets, per-user layout | — | — | — | all | L | S | W8 |
| reports | report classes per module (list in the brief) | — | <module>.reports.view, export | — | all | F + server charts | S/G/P | W8 |

## Rules carried into every wave

- Stock is deducted once, on `OrderCompleted`, guarded by a unique `(order_id, ingredient_id, type)` movement. Refund or cancel reversal follows a setting. Negative stock: allow and alert, or block.
- Webhooks and payments use idempotency keys with unique indexes.
- Numbering, stock and gift card balances use transactions with row locks.
- Catalog data is soft deleted. Order lines keep a snapshot of name, price and tax.
- `Model::preventLazyLoading()` stays on outside production.

## Demo data

- Tenant 1: an original African restaurant in Australia (AUD, GST 10% inclusive, 2 branches).
- Tenant 2: a second restaurant to prove isolation.
