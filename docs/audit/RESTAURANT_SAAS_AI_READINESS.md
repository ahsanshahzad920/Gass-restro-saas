# Restaurant SaaS — AI Ordering Agent Readiness

**Purpose:** assess how ready the current code is for a future conversational **AI Restaurant Ordering Agent** ("I want a spicy chicken burger, add extra cheese and fries, deliver it to my home"). Nothing here is implemented by this audit. Audited 7 December 2026.

## 1. What already exists

The website already has a small AI feature: the **"What should I eat?" concierge**.

| Aspect | Current behaviour | Evidence |
|---|---|---|
| Endpoint | `POST /api/v1/concierge` on the restaurant host, 20 requests/hour per restaurant+IP, 404 unless the website and its `enable_ai` flag are on | `routes/api-tenant.php`, `Site\ConciergeController` |
| Model call | Anthropic Messages API (`config('services.anthropic.model')`, default `claude-haiku-5-5`), 8 s timeout, JSON-schema output `{message, item_ids}`, system prompt cached per restaurant for 10 min | `App\Support\Website\AiConciergeService::claude()` |
| Grounding | The prompt contains only this restaurant's available menu (id, name, price, category, tags, short description); returned ids are **filtered to real, in-stock items** | `available()`, `ask()` |
| Safety | "Never invent dishes, prices or allergen facts"; refusal handling; on any failure falls back to keyword rules (spicy, vegan, vegetarian, "under N", sharing) | `systemPrompt()`, `rules()` |
| Output | Up to 4 dish cards with an "add" link that opens the options when needed | `cards()` |
| Limits | Single question, no conversation history, no cart actions, no ordering, no customer context | — |

## 2. Readiness matrix

| Capability | Status | Evidence | Integration recommendation |
|---|---|---|---|
| Tenant identification | **EXISTING** | `InitializeTenancyByHost` + `HostResolver::resolve()`; `tenant.api` route group | Mount the agent API in `routes/api-tenant.php` so every tool call runs inside the restaurant's tenancy |
| Menu search | **PARTIAL** | `OnlineOrderPage::items()` substring on `search_name`; `Catalog::filtered()`; concierge sends the whole menu to the model | Add a `searchMenu(query, filters)` tool on top of `Catalog` (name, category, tags, spice, veg/halal, price); full menu-in-prompt is fine for small menus |
| Food details | **EXISTING** | `MenuItem` (description, calories, spice, veg, halal, serves, `contains_note`), `Catalog::modalData()` | Expose as `getItem(id)` returning sizes + option groups with min/max and prices |
| Variants and modifiers | **EXISTING** | `menu_item_variations`, `addon_groups` (`min_select`, `max_select`), `addons` (`price_minor`, `max_quantity`) | Return the rules so the agent can ask follow-up questions ("which size?") |
| Availability | **PARTIAL** | `is_active`, `sold_out_until`, branch limits, `Menu::openAt()` menu hours; opening/special hours and `paused_until` not enforced | Build one `Availability` service and call it from both `PlaceOrder` and the agent |
| Pricing | **PARTIAL** | Authoritative calculation exists only inside `PlaceOrder::price()` (private) + `Pricing::discounts()` + `TaxEngine` | Extract a public `QuoteOrder` (same code path, no writes) so the agent shows exactly the price `PlaceOrder` will charge |
| Opening hours | **PARTIAL** | `Support\Website\Hours::state()` (display only) | Reuse for "are you open?" answers; enforce at order time (see Security S2) |
| Delivery eligibility | **MISSING** | `delivery_zones`, `customer_addresses` schema only; website delivery links out to Uber Eats/DoorDash | New: zone check (radius/polygon), fee, min order, ETA; geocoding provider needed |
| Customer authentication | **EXISTING** | `customer` session guard, `api-customer` Sanctum tokens | Use the session guard for the website widget |
| Conversation history | **MISSING** | — | New table, e.g. `ai_conversations` / `ai_messages` (tenant-owned) |
| Customer memory | **PARTIAL** | Order history (`orders.customer_id`), loyalty, `site_usual` cookie (last 10 items); no stored preferences | Derive "usual order" from past orders; any stored preference needs consent and a new table |
| Cart building | **PARTIAL** | `SiteCart` session (`add`, `addAddon`, `setQuantity`); JSON endpoints `/site/cart/*` | Agent tools can call `SiteCart` server-side so the visible cart and the agent stay in sync |
| Draft order creation | **MISSING** | No draft concept; `OrderStatus::AwaitingPayment` exists but is unused by the website | Either the session cart *is* the draft, or add a `draft` status kept out of the KDS |
| Draft order editing | **PARTIAL** | Cart lines can be added/removed; no "change size of line 2" method | Add `SiteCart::replace(index, …)` |
| Explicit confirmation | **PARTIAL** | Checkout requires pressing "Place order" in `OnlineOrderPage` | Keep a hard rule: only a human click (or an explicit "confirm" with a summary just shown) calls `PlaceOrder` |
| Final order submission | **EXISTING** | `PlaceOrder::handle()` with idempotency key | Reuse unchanged with `OrderChannel::Website` (or a new `ai` channel for reporting) |
| Order tracking | **PARTIAL** | Status + history exist; customers only see a list on `/account` | Add `getOrderStatus(reference)` for the signed-in customer or the same session |
| Human support handoff | **PARTIAL** | Website contact form, `call-waiter`, staff notifications via `NotificationHub` | Add a "talk to staff" tool that notifies the branch (and optionally WhatsApp) |
| Security | **PARTIAL** | Tenant isolation, rate limiting, server-side pricing, ids validated against the menu | Add per-conversation limits, tool allow-list, prompt-injection-safe tool design, no free-form SQL, logging |

Counts: EXISTING 5 · PARTIAL 11 · MISSING 3 (delivery eligibility, conversation history, draft order) · UNKNOWN 0.

## 3. Recommended future architecture (not implemented)

```
Website chat widget (Blade + Alpine, streams via SSE)
        │  POST /api/v1/agent/messages   (routes/api-tenant.php, tenant.api, throttle)
        ▼
AgentController ──► AgentGateway (LLM provider interface; Anthropic first)
        │                 │ tool calls (JSON schema)
        │                 ▼
        │        Tool layer (PHP, runs inside tenancy):
        │          searchMenu, getItem, checkAvailability, quote,
        │          cartAdd / cartUpdate / cartRemove (SiteCart),
        │          checkDelivery (new), getOrderStatus, handoffToStaff
        │                 │
        ▼                 ▼
ai_conversations / ai_messages (tenant-owned)      Existing services:
                                                   Catalog, Menu::openAt, SiteCart,
                                                   Pricing, TaxEngine, PlaceOrder
```

| Component | Reuse | New work |
|---|---|---|
| Laravel AI gateway | `AiConciergeService` HTTP call pattern, config `services.anthropic.*`, fallback idea | `AgentGateway` interface + Anthropic implementation with tool use and streaming |
| LLM provider abstraction | — | Interface so the provider/model can change per plan |
| Tenant-specific context | `tenant()`, `Catalog`, `Hours`, `TenantSettings`, concierge system prompt | Prompt builder: restaurant name, hours, order types, currency, policies |
| Secure backend tools | `Catalog`, `SiteCart`, `Pricing`, `TaxEngine`, `PlaceOrder`, `ChangeOrderStatus` (read only) | Thin tool classes; **all prices from the server**; the model never sends prices |
| Conversation storage | `BelongsToTenant` + `TenantSchema::owned()` pattern | `ai_conversations`, `ai_messages` tables, retention job |
| Customer memory | `orders`, `customers`, loyalty | Opt-in preferences; summarise past orders |
| Redis / queue | Database queue in place; Redis available via predis | Streaming is synchronous (SSE); queue only for summaries/analytics |
| Chat widget | Website JS (`website-shop.js`), concierge UI, cart count updates | Chat UI with streaming text and dish cards |
| Streaming | — | Server-sent events endpoint |
| Draft order workflow | Session cart | `QuoteOrder` + summary card + confirm step |
| Existing order service | `PlaceOrder::handle()` (idempotent) | New `OrderChannel` value for attribution (optional) |
| Customer confirmation | "Place order" button | Mandatory confirm card; agent cannot place without it |
| Tenant isolation | Fail-closed scope, host resolution, `tenant.api` group | Cross-restaurant tests in the style of `tests/Feature/Access/SessionLeakageTest.php` and `tests/Feature/Restaurant/*Test.php` (a shared `TwoTenants` dataset is planned in `docs/modules/ARCHITECTURE.md` but was not found in `tests/`) |

## 4. Prerequisites before an AI agent

1. **Public price quote** (`QuoteOrder`) shared with `PlaceOrder`, so displayed and charged prices can never differ.
2. **Availability guard** (opening hours, special hours, pause) enforced in `PlaceOrder`.
3. **Delivery** (zones, fee, address capture) if "deliver it to my home" is in scope; today the website cannot take delivery orders.
4. **Online payment** if the agent should take paid orders; today orders are pay-at-counter.
5. **Customer status notifications** for order tracking.
6. Conversation storage with retention and a privacy notice.
