# Uber Eats marketplace sync: plan (not built)

Uber Direct (built) sends Uber couriers to orders placed on the restaurant's own website.
The Uber Eats **marketplace** is different: customers order inside the Uber Eats app, and those
orders must flow into our POS/KDS while our menu stays in sync on Uber Eats.

## What exists today

- `Back office → Delivery apps` (`/manage/{r}/delivery-apps`): one integration per branch.
  - "Try it out" uses `FakeUberEatsDriver`, which sends nothing. A test order button creates a sample order.
  - "Live" uses `UberEatsDriver`, with the client ID, secret and store ID entered by the owner.
- Incoming orders: `POST /webhooks/delivery/{integration-ulid}`. The request is HMAC-verified, then `Aggregators::receive()` creates one order per Uber order (idempotent), on channel "Delivery app".
- Status push: `PushDeliveryStatus` sends accept, ready and cancel back to Uber.
- Menu push: `syncMenu()` uploads the branch's items.
- The landing page's "Works with Uber Eats" is a logo strip only.

## Why it is not live

Uber Eats' Marketplace APIs (Order Integration, Menu, Store) are **partner-only**. We need:

1. An approved **Uber Eats Technology Partner** agreement for Dine In, with a production client ID and secret per region (AU first).
2. Each restaurant onboarded as an Uber Eats merchant, plus **store provisioning** that links their Uber store to our app. Uber's OAuth "provisioning" flow lets the owner authorise us for their store.
3. A webhook URL and signing secret registered with Uber, plus Uber's certification test run.

## Work to do after approval

| Area | Work |
|---|---|
| Auth | OAuth authorization-code flow for store provisioning; store tokens encrypted per integration; refresh. |
| Orders | Map Uber order payload (items, modifiers, special instructions, customer first name, delivery vs pickup) to `PlaceOrder`; accept/deny within Uber's time limit (auto-accept setting); push ready / cancel; handle `orders.cancel` and `orders.scheduled.notification`. |
| KDS/POS | Orders arrive as status New on the KDS with an "Uber Eats" badge; prep time from branch default; printing as for other orders. |
| Menu | Full menu upload (categories, items, modifier groups, prices incl. tax, photos, availability hours); item sold-out toggles push suspension to Uber; nightly re-sync. |
| Store | Pause/resume store from the back office (busy mode); holiday hours. |
| Money | Uber pays the restaurant; we record Uber orders as paid by "Uber Eats" for reports (no card handling on our side). |
| Testing | Uber sandbox stores, certification checklist, contract tests with recorded payloads. |

Estimate: 2–3 weeks of build after partner approval, plus Uber's certification lead time.
