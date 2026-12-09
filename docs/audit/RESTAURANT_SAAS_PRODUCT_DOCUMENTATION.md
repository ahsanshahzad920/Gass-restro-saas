# Dine In — Restaurant SaaS Platform

## Product Documentation, Sales Guide and Growth Plan

*Prepared from a read-only review of the application's source code, 7 December 2026. Every feature marked "Available" was checked in the code. Screenshots come from the local demo environment and show fictional demo restaurants.*

> **How to read this document.** Each capability carries one of three labels:
> **[Available]** built and working in the current software ·
> **[Partial]** some of it is built, with limits noted ·
> **[Not yet]** not built today; a recommendation or future plan.
> Nothing in this document promises a specific increase in sales, a reduction in costs or a guaranteed result.

---

## 1. Executive summary

**Dine In** is a multi-restaurant software platform (SaaS). One installation serves many independent restaurants. Each restaurant gets:

- its own **branded ordering website** with a choice of designs, its own web address and support for its own domain name;
- **online ordering** for pickup and **table ordering by QR code**;
- a **back office** for menus, orders, customers, promotions, staff and reports;
- a **point of sale (POS)** for the counter and a **kitchen display screen (KDS)**, with receipt and kitchen printers;
- **customer growth tools**: vouchers, automatic promotions, a loyalty points programme and gift cards;
- **operations tools**: table and floor plans, reservations and waitlist, inventory with recipes and suppliers;
- **reports**: around 50 report types, plus a live dashboard per branch.

The platform team manages all restaurants, plans and subscriptions from one central admin panel, with built-in subscription billing through Stripe and PayPal.

**Main strengths today:** a complete in-restaurant toolset (POS, KDS, tables, inventory, reservations), strong growth tools, careful separation of each restaurant's data, accurate server-side pricing and tax, and multi-language support (English, Urdu, Arabic with right-to-left layout).

**Main limits today:** website orders are for **pickup or table service only** (delivery from the website links to Uber Eats or DoorDash, or shows "coming soon"); website orders are **paid at the restaurant** (no online card payment for food yet); customers get an on-screen confirmation but **no automatic status messages**; and opening hours are shown but **not enforced** when an order is placed.

---

## 2. Product overview

### What is Dine In?

Dine In is software a restaurant rents monthly or yearly instead of building its own. It gives the restaurant a professional website that takes orders, and the tools to run the restaurant behind it.

### What problem does it solve?

Many restaurants take orders through phone calls, chat messages and walk-ins, and run the counter, kitchen and stock on paper or on several unconnected systems. This leads to:

- orders written down wrongly, or prices and extras charged inconsistently;
- no single view of what was sold, when and to whom;
- dependence on outside apps for any online presence;
- no easy way to reward regular customers or run a promotion.

### Who is it for?

| Customer type | Why it fits |
|---|---|
| Independent restaurants, cafés, fast-food and dessert shops | Ready-made website and ordering without building software |
| Restaurants with dine-in tables | QR table ordering, floor plans, reservations, KDS |
| Small chains (several branches) | Branches with their own hours, staff access, reports per branch |
| Restaurants wanting regular customers | Loyalty, vouchers, gift cards, customer history |

### How is it different from managing orders manually?

| Manual way | With Dine In |
|---|---|
| Staff write orders from phone calls | Guests choose items, sizes and extras themselves on the website or the table QR menu **[Available]** |
| Prices and extras calculated by hand | The system calculates every price, extra, discount and tax **[Available]** |
| Kitchen reads handwritten slips | Orders appear on the kitchen screen and kitchen printer **[Available]** |
| No record of who ordered what | Customer profiles, order history, points and notes **[Available]** |
| Promotions announced verbally | Vouchers and automatic time-based promotions applied by the system **[Available]** |
| End-of-day totals added up on paper | Daily finance, cash counts and around 50 reports **[Available]** |

---

## 3. How the platform works, end to end

![System architecture](assets/diagram-architecture.svg)

*Conceptual diagram.*

| # | Step | Status | What happens |
|---|---|---|---|
| 1 | Platform team creates or approves restaurants | **[Available]** | Restaurants sign up themselves at `/signup`, or the platform team manages them in the Platform panel (approve, reject, suspend, sign in as the owner to help). |
| 2 | Restaurant gets its own account | **[Available]** | The owner gets a back office at `/manage/{restaurant}`, a web address `restaurant-name.platform-domain`, and a subscription plan (free trial, Stripe or PayPal). |
| 3 | Restaurant configures its business | **[Available]** | Branches, opening hours, taxes, currency, languages, staff and roles, printers, notification channels. A "Getting started" checklist guides the owner. |
| 4 | Restaurant manages its menu | **[Available]** | Menus (online / POS), categories, products, photos, sizes, option groups (extras, toppings, sauces) with minimum/maximum choices, sold-out switch, branch limits. |
| 5 | Restaurant publishes its website | **[Available]** | Pick a design (fast-food, heritage, dessert), set colours, logo, sections, pages, blog, SEO; connect its own domain; publish. |
| 6 | Customers visit the website | **[Available]** | Fast, mobile-friendly pages with "open now" status, featured dishes and specials. |
| 7 | Customers browse the menu | **[Available]** | Categories, search, sold-out labels, dish details, optional 3D dish scenes. |
| 8 | Customers customise items | **[Available]** | Choose size and extras; the system enforces each group's rules. |
| 9 | Customers add items to the cart | **[Available]** | One-tap add, "make it a meal" suggestion, "order your usual again". |
| 10 | Customers check out | **[Partial]** | Name, phone, notes, voucher or gift card code, optional tip. **Pickup and table orders only; payment at the restaurant** (gift cards can pay online). |
| 11 | Restaurant receives the order | **[Available]** | Order appears on the kitchen screen, prints a kitchen ticket, and staff get a notification. |
| 12 | Restaurant processes the order | **[Available]** | Accept → preparing → ready → completed (or cancel), take payment (cash, card, gift card, split bill), refund with reasons. |
| 13 | Customer receives order updates | **[Partial]** | On-screen order number at checkout; signed-in customers see status in their account. **No automatic SMS, email or WhatsApp updates yet.** |
| 14 | Restaurant manages its business | **[Available]** | Live dashboard ("Hub"), reports, customers, loyalty, inventory, reservations, staff, backups. |

---

## 4. One platform, many restaurants (multi-tenant model)

![Multi-tenant model](assets/diagram-multitenant.svg)

*Conceptual diagram.*

**In simple terms:** Dine In works like a shopping centre. The building (the software, servers and database) is shared, but every shop (restaurant) has its own locked unit. Each restaurant sees only its own menu, orders, customers, staff and settings.

| Concept | How Dine In does it | Status |
|---|---|---|
| One platform | A single application and database serve every restaurant | **[Available]** |
| Independent restaurants | Each restaurant is a separate account with its own owner and staff | **[Available]** |
| Separate menus, orders, customers, settings | Every record is stamped with its restaurant; the system refuses to read data when it does not know which restaurant is active | **[Available]** |
| Own web address | `restaurant-name.platform-domain` for every restaurant | **[Available]** |
| Own domain name | e.g. `www.myrestaurant.com`, after a DNS check proves ownership | **[Available]** |
| Features by plan | Modules (POS, inventory, loyalty, reservations, delivery apps, website …) switch on according to the plan and the owner's choice | **[Available]** |
| Central management | Platform panel for restaurants, plans, subscriptions, payments, landing page, support tools | **[Available]** |
| One staff login, several restaurants | A person can work for more than one restaurant with one login | **[Available]** |

**Why it matters commercially:** a new restaurant can be onboarded without building or installing anything new, and every improvement to the platform reaches all restaurants at once.

---

## 5. Restaurant owner journey

![Owner journey](assets/diagram-owner-journey.svg)

| Step | What the owner does | Status |
|---|---|---|
| Registration | Three-step signup: personal details, restaurant name with a live web-address check, plan and payment (free trial, Stripe or PayPal) | **[Available]** |
| Approval | Depending on platform settings, the restaurant may wait for platform review before going live | **[Available]** |
| Account setup | Getting-started checklist; security with two-factor sign-in; invite staff by email | **[Available]** |
| Business details | Branches, address, time zone, opening hours, receipt header/footer, tax number | **[Available]** |
| Taxes and currency | Tax rates (inclusive or added on top), rounding, currency, languages | **[Available]** |
| Menu setup | Menus, categories, products, photos, sizes, option groups, translations | **[Available]** |
| Website configuration | Theme, colours, logo, home page sections, pages, blog, gallery, FAQ, team, testimonials, SEO, social links | **[Available]** |
| Own domain | Add a domain, follow DNS instructions, automatic verification | **[Available]** |
| Publish | Switch the website live; until then visitors see the online menu | **[Available]** |
| Table QR codes | Download QR codes and printable table tents | **[Available]** |
| Receive and manage orders | KDS, order list, POS, printers | **[Available]** |
| Delivery apps | Connect Uber Eats; delivery orders arrive like other orders | **[Available]** (live connection not tested in this review) |
| View reports | Hub dashboard and around 50 reports with CSV/Excel export | **[Available]** |
| Online card payments for food | — | **[Not yet]** |
| Own delivery from the website | — | **[Not yet]** |

---

## 6. Customer ordering journey

![Customer journey](assets/diagram-customer-journey.svg)

*Conceptual diagram based on the current code.*

![Restaurant website on a desktop](assets/site-fastfood-home.png)

*Screenshot: fast-food theme, local demo environment (fictional "Stack'd Burgers" demo restaurant).*

![Online ordering page](assets/online-order.png)

*Screenshot: online ordering page with categories, search and the order panel (fictional "Saffron House" demo restaurant).*

| Step | Customer experience | Status |
|---|---|---|
| Visit the website | Branded home page, "open now / opens at" badge, featured dishes | **[Available]** |
| Or scan a table QR code | Opens the menu for that table; the order goes to the kitchen marked with the table | **[Available]** |
| Browse | Categories, search, sold-out labels, dish details, dietary and spice tags | **[Available]** |
| Ask for a suggestion | "What should I eat?" helper suggests up to 4 dishes from the live menu (AI if configured, otherwise simple rules) | **[Available]** (optional, per restaurant) |
| Customise | Size and extras with clear rules (e.g. "choose 1 to 2 sauces") | **[Available]** |
| Cart | Running total, quantity buttons, "make it a meal" suggestion, "order your usual again" | **[Available]** |
| Checkout | Name, phone, notes, voucher or gift card code, optional tip; discounts shown before ordering | **[Available]** |
| Pay | At the counter or when the bill comes; a gift card can pay online | **[Partial]** |
| Confirmation | "Thank you! Your order number is 12" with the total | **[Available]** |
| Account | Register, verify email, see recent orders with status, loyalty points and reservations | **[Available]** |
| Live order tracking and status messages | — | **[Not yet]** |
| Delivery from the restaurant's own website | Links to Uber Eats / DoorDash if set, otherwise "coming soon" | **[Not yet]** |
| Order for a later time from the website | — | **[Not yet]** (available at the POS) |

![Mobile view](assets/site-phone.png)

*Screenshot: the same website on a phone-sized screen.*

---

## 7. Feature catalogue

Only verified features are listed as Available.

### 7.1 Restaurant website

| Feature | What it does | Who uses it | Business benefit | Customer benefit | Status |
|---|---|---|---|---|---|
| Website themes | Three ready designs (fast-food, heritage, dessert) with brand colours, fonts and logo | Owner | Professional site without a web designer | Clear, attractive menu | **[Available]** |
| Section builder | Turn on/off and order ~30 home-page sections (hero, menu grid, combos, build-your-own, offers, reviews, map and hours, newsletter …) | Owner | Tailor the site to the concept | Finds what matters quickly | **[Available]** |
| Pages and blog | About, contact, gallery, FAQ, team, blog posts, custom pages | Owner | Tell the restaurant's story; SEO content | More information before ordering | **[Available]** |
| SEO | Page titles, social sharing previews, sitemap, robots, structured data | Platform | Better chance of being found in search (no ranking is guaranteed) | — | **[Available]** |
| Own domain | Connect `www.yourrestaurant.com` | Owner | Own brand identity | Trust | **[Available]** |
| Languages | English, Urdu and Arabic, including right-to-left layouts | Owner, guests | Serve more communities | Read the menu in their language | **[Available]** |
| Reservations form | Guests request a table online | Guests, staff | Fewer phone calls | Book any time | **[Available]** |
| Contact, newsletter, call waiter | Website forms that reach staff | Guests, staff | Captures enquiries and subscribers | Easy contact | **[Available]** |
| 3D dish scenes | Optional animated dish models | Guests | Distinctive look | Engaging browsing | **[Available]** |
| Page speed | Pages are cached per restaurant and language | Platform | Handles traffic peaks better | Fast pages | **[Available]** |

### 7.2 Menu management

| Feature | What it does | Benefit | Status |
|---|---|---|---|
| Multiple menus | Separate menus for online and POS, per branch, with serving hours (also past midnight) | Breakfast/lunch/late-night menus run themselves | **[Available]** |
| Categories and products | Photos, descriptions, translations, price, "was" price, cost price, calories, spice level, vegetarian/halal, serves N | Rich, accurate menu | **[Available]** |
| Sizes | Small/medium/large with their own prices | Correct pricing per size | **[Available]** |
| Option groups | Extras, toppings, sauces, "make it a meal" with min/max choices and extra prices | Upselling and fewer mistakes | **[Available]** |
| Sold out | Mark an item sold out until the end of the business day | No orders for unavailable dishes | **[Available]** |
| Branch limits | Sell an item only at chosen branches | Multi-branch control | **[Available]** |
| Online menus with QR codes | Named online menus at their own address, with QR codes and printable table tents | Contactless menus in minutes | **[Available]** |
| Recipes and ingredients | Link products to ingredients for stock control | Know food cost | **[Available]** |
| Allergen and dietary editing in the back office | Tags exist in the data and show on the site, but no editing screen was found | — | **[Partial]** |
| Per-item time schedules | Data structure exists, not active | — | **[Not yet]** |

### 7.3 Online ordering, cart and checkout

| Feature | What it does | Benefit | Status |
|---|---|---|---|
| Pickup ordering | Order on the website, collect at the restaurant | A direct ordering channel | **[Available]** |
| Table QR ordering | Order from the table; goes straight to the kitchen | Faster table turns, fewer order errors | **[Available]** |
| Server-side pricing | Every price, extra, discount and tax is recalculated by the system | Customers can't change prices; totals are correct | **[Available]** |
| Vouchers and promotions at checkout | Codes and automatic offers applied with clear messages | Promotions work online without staff | **[Available]** |
| Gift card payment online | Use a gift card balance on a web order | Gift card sales become online revenue | **[Available]** |
| Tips | Optional tip percentage | Staff income | **[Available]** (if enabled) |
| Duplicate-order protection and rate limit | Prevents double orders and floods | Fewer bogus orders | **[Available]** |
| Online card payment | — | — | **[Not yet]** |
| Delivery orders with fee and zones | Data structure for zones exists; not active | — | **[Not yet]** |
| Ordering only while open | Hours are displayed but not enforced at checkout | — | **[Not yet]** |

### 7.4 Order management, POS and kitchen

| Feature | What it does | Status |
|---|---|---|
| Point of sale | Staff PIN sign-in, menu by category/search, sizes/options, dine-in / takeaway / delivery / pick-up with time, tables, send to kitchen | **[Available]** |
| Split payments | Cash, card, gift card; split by amount or by item; change calculation | **[Available]** |
| Extra rounds | Add more items to an open table order; new kitchen ticket | **[Available]** |
| Kitchen display (KDS) | Tickets by station, start/ready per item, bump, late warnings, sound cue | **[Available]** |
| Printing | Kitchen tickets and receipts on network/USB printers through a small print agent | **[Available]** |
| Customer display | Second screen showing the order to the guest | **[Available]** |
| Order statuses | New → accepted → preparing → ready → (out for delivery) → completed, or cancelled, with full history | **[Available]** |
| Refunds | Full or partial with reason codes | **[Available]** |
| Registers and cash | Opening float, cash in/out, X/Z reports, variance, day close | **[Available]** |
| Delivery apps | Uber Eats orders arrive in the same flow; status pushed back | **[Available]** |

### 7.5 Customers and growth

| Feature | What it does | Benefit | Status |
|---|---|---|---|
| Customer profiles | Contact details, notes, order count, total spent, last order, points, tier | Know your regulars | **[Available]** |
| Customer accounts on the website | Register, verify email, view orders, points and bookings | Convenience | **[Available]** |
| Vouchers | Single codes or bulk-generated codes, usage limits per customer | Trackable campaigns | **[Available]** |
| Automatic promotions | By day, time, product, category, order type, minimum spend | "Happy hour" without staff effort | **[Available]** |
| Loyalty programme | Points per amount spent, tiers with multipliers, rewards (free dish, amount, percent, voucher), bonus-point promotions, expiry | Reasons to return | **[Available]** |
| Gift cards | Sell single cards or batches, balances, expiry, liability report | Up-front revenue and gifting | **[Available]** |
| Newsletter subscribers | Collected from the website | Contact list (no sending tool built in) | **[Partial]** |
| Saved delivery addresses | Data structure only | — | **[Not yet]** |

### 7.6 Operations

| Feature | Status |
|---|---|
| Floors, zones, tables with QR codes, merge/split, time blocks | **[Available]** |
| Reservations with table assignment, status steps, no-shows, settings per branch | **[Available]** |
| Waitlist with quoted wait and SMS when the table is ready | **[Available]** (SMS needs Twilio set up) |
| Inventory: units, ingredients, stock per branch, recipes, automatic deduction when orders complete, waste, counts, low-stock alerts | **[Available]** |
| Suppliers, purchase orders, receiving, transfers between branches | **[Available]** |

### 7.7 Analytics and reports

| Feature | Status |
|---|---|
| Hub dashboard per branch: today's sales vs last week, orders, average ticket, tables in use, low stock, best sellers, 7-day chart; customisable widgets | **[Available]** |
| Reports (about 50): sales, products, categories, payments, tax, staff, POS, gift cards, inventory, loyalty, reservations; by branch and business-day range; CSV/Excel export | **[Available]** |
| Reservation and gift card analytics pages | **[Available]** |
| Inventory overview (value, low stock, waste rate, top suppliers) | **[Available]** |
| Customer segmentation for marketing | **[Not yet]** |

### 7.8 Administration and security

| Feature | Status |
|---|---|
| Roles: Owner, Manager, Cashier, Waiter, Kitchen, Inventory, Accountant; custom roles | **[Available]** |
| Branch access per staff member, POS PINs with lockout | **[Available]** |
| Two-factor sign-in (can be required for all staff), sign out everywhere | **[Available]** |
| Activity log and sign-in log | **[Available]** |
| Data export and owner backups | **[Available]** |
| Notification channels: email, in-app, SMS (Twilio), WhatsApp (Cloud API), push (Firebase), with test sends | **[Available]** (needs the restaurant's accounts with those providers) |
| Subscription and invoices for the restaurant's own plan | **[Available]** |

---

## 8. Business benefits

| Area | How Dine In helps (based on available features) |
|---|---|
| Accuracy | Prices, extras, discounts and taxes are calculated by the system for every channel, and copied onto each order so history never changes. |
| Speed of service | Orders from the website, tables and POS go straight to the kitchen screen and printers. |
| Visibility | One place shows every order, its status history and its payments, per branch. |
| Control | Roles, branch access, PINs and logs show who did what. |
| Repeat business | Loyalty points, rewards, vouchers and gift cards are built in. |
| Cost awareness | Recipes and stock movements show food cost and waste. |
| Brand | The restaurant's own website and domain, in its own colours and languages. |

These are capabilities, not promised outcomes. Results depend on how each restaurant uses them.

---

## 9. Sales and business growth opportunities

### A. Direct online ordering

A restaurant's own website with pickup and table ordering gives it a **direct channel** where the customer relationship and order data stay with the restaurant. Restaurants that also use third-party marketplaces can point regular customers to their own site for pickup. This may reduce how many orders depend on marketplaces; Dine In does not guarantee any change in commission costs or order volume. **Today:** pickup and table ordering **[Available]**; delivery from the own website **[Not yet]**.

### B. Customer retention

- Customer accounts with order history and loyalty balances **[Available]**.
- Points, tiers, rewards and bonus-point promotions **[Available]**.
- "Order your usual again" on the same device **[Available]**.
- Automatic "we miss you" messages or birthday offers **[Not yet]**.

### C. Upselling and cross-selling

| Idea | Status |
|---|---|
| Extra toppings, sauces, sizes through option groups | **[Available]** |
| "Make it a meal" suggestion after adding an item (uses an option group named "meal") | **[Available]** |
| Combos / set meals shown on the website | **[Available]** (set-meal flag and combos section) |
| Higher-value options shown with clear extra prices | **[Available]** |
| "What should I eat?" dish suggestions | **[Available]** (optional) |
| Smart "goes well with" drink or side suggestions based on order data | **[Not yet]** |

### D. Marketing opportunities

| Tool | Status |
|---|---|
| Discount campaigns by day, time, product, category | **[Available]** |
| Voucher codes (single or bulk, with limits) | **[Available]** |
| Website promo banners, promo strip, special offers sections | **[Available]** |
| Newsletter sign-up collection | **[Available]** |
| Sending email campaigns to customers | **[Not yet]** |
| WhatsApp marketing campaigns | **[Not yet]** (WhatsApp sending exists for notifications, not campaigns) |
| Customer segmentation (e.g. "ordered 3+ times, not in 30 days") | **[Not yet]** |
| Marketing consent per customer | **[Available]** (stored; no campaign tool uses it yet) |

### E. Operational efficiency

Digital ordering means fewer orders taken by phone and written by hand; the kitchen screen and printers route orders by station; statuses and history make it clear where each order is; daily finance and cash counts simplify closing. These features are **[Available]**; the size of any time saving depends on the restaurant.

### F. Customer experience

Easy browsing with categories and search, clear extras rules, transparent prices with tax shown, mobile-friendly pages, multi-language menus, and table ordering without waiting for staff are **[Available]**. Automatic order status messages are **[Not yet]**.

### G. Business insights

| Question | Available data |
|---|---|
| Which products sell best? | Product and category sales reports, best-sellers widget **[Available]** |
| How are sales performing? | Sales by branch and business day vs the previous period **[Available]** |
| When are the busy times? | Sales and order reports by period; hourly breakdown is **UNKNOWN** (not confirmed in this review) |
| Are promotions working? | Coupon redemptions are recorded per order **[Available]**; a dedicated campaign performance report is **UNKNOWN** |
| What do customers prefer? | Customer history and loyalty reports **[Available]**; preference analysis **[Not yet]** |

---

## 10. Sales pitch

### 30-second pitch

"Dine In gives your restaurant its own ordering website, table QR ordering, a POS and a kitchen screen in one system. Guests choose their own sizes and extras, the system works out the price and tax, and the order goes straight to your kitchen. You also get loyalty points, vouchers, gift cards and reports, so you can see what sells and bring customers back. It works on your own web address, in English, Urdu or Arabic."

### 2-minute pitch

"Most restaurants we talk to take orders by phone and chat, write them by hand, and have no real record of their customers. Dine In brings that together.

First, your **own website**, in your colours, on your own domain if you like, with your full menu, photos, and an 'open now' badge. Guests order for **pickup**, or scan a **QR code on the table** and order to that table.

Second, **accuracy**. Guests pick sizes and extras themselves, with your rules, like 'choose up to two sauces'. The system calculates every price, discount and tax, so there are no arguments at the counter.

Third, the **kitchen and counter**. Orders land on a kitchen screen and printer. Your staff use the POS for walk-ins, split bills and card or cash, and you close the day with cash counts and reports.

Fourth, **growth**. You get loyalty points and rewards, voucher codes, automatic happy-hour promotions and gift cards, and a dashboard that shows today's sales against last week, best sellers and stock that's running low.

If you also use Uber Eats, those orders can come into the same kitchen flow. Shall I show you how an order travels from a guest's phone to your kitchen?"

### Pain points and answers

| Pain point | How Dine In addresses it |
|---|---|
| Wrong orders from phone/chat | Guests choose items and extras themselves; rules prevent invalid choices |
| Price and discount mistakes | Server-side calculation of prices, discounts and taxes |
| Busy staff at peak times | Table QR and website pickup orders go straight to the kitchen |
| No customer data | Customer profiles, accounts, order history, loyalty |
| No way to reward regulars | Points, tiers, rewards, vouchers, gift cards |
| No idea what sells | Hub dashboard and around 50 reports |
| Stock running out unnoticed | Recipes, automatic deduction, low-stock alerts |
| Several branches, no overview | Branch-level data with "all branches" dashboards |

### Key selling points

1. One system for website, table ordering, POS, kitchen and reports.
2. Accurate, rule-based customisation and pricing.
3. Built-in loyalty, vouchers, promotions and gift cards.
4. Own branding, own domain, three languages including right-to-left.
5. Strong separation of each restaurant's data; role-based staff access and two-factor sign-in.

### Demo talking points

- "Watch the price change as I pick a large size and extra cheese; the kitchen sees exactly this."
- "This QR code is for table 4; the order arrives on the kitchen screen tagged 'Table 4'."
- "Here's the voucher being checked: it explains why it doesn't apply on Sunday."
- "This dashboard compares today with the same day last week."

### Common objections

| Objection | Suggested answer |
|---|---|
| "My customers use delivery apps." | "Keep them; Dine In can take Uber Eats orders into the same kitchen flow. Your own site gives regulars a direct option for pickup and table orders." |
| "Can customers pay online?" | "Not today. Website orders are paid at the restaurant, and gift cards can be used online. Online card payment is on the roadmap." (Do not promise a date.) |
| "Can I deliver with my own riders through the website?" | "Not yet. The POS can record delivery orders, and the website can link to your delivery partners." |
| "My staff aren't technical." | "Roles limit what each person sees; the POS uses a simple PIN; the kitchen screen is touch-friendly." |
| "What about my data?" | "Each restaurant's data is separated, staff access is role-based, and you can export your data." |
| "What does it cost?" | Use the current official price list. (Prices are set in the platform; none are stated in this document.) |

### Discovery questions

1. How do you take orders today (phone, chat, walk-in, apps)? Roughly how many per day?
2. Do you serve at tables? How many tables and branches?
3. Do you use any delivery apps? Which?
4. How do you handle extras and special requests today?
5. Do you run promotions or a loyalty card?
6. How do you track stock and food cost?
7. Who on your team would use the system, and on what devices?
8. Which languages do your customers prefer?
9. Do you need online card payment or own-rider delivery right away? (Both are **[Not yet]**.)

### Recommended demo sequence

Website → menu and customisation → cart and voucher → place a test order → kitchen screen → order status and payment at the POS → menu editing → loyalty and vouchers → Hub dashboard and reports.

---

## 11. Demonstration guide

Use the demo environment only (fictional restaurants, test data). Do not use real customer details.

| # | Step | What to show | Talking point |
|---|---|---|---|
| 1 | Restaurant website | Home page of a demo restaurant on desktop and phone | "This is the restaurant's own site, in its own colours." |
| 2 | Branding | Website Appearance screen: theme, colours, logo, sections | "Change the look without a designer." |
| 3 | Browse | Categories, search, sold-out label, dish details | "Guests find dishes fast; sold-out items can't be ordered." |
| 4 | Customise | Add a dish with sizes and option groups; show the rule message | "The menu rules prevent impossible orders." |
| 5 | Cart | Quantity changes, "make it a meal" suggestion | "Natural upsell at the right moment." |
| 6 | Checkout | Enter a test name, apply a demo voucher, place a pickup order | "Prices and discounts are calculated by the system." |
| 7 | Restaurant receives it | KDS shows the ticket; mention printer ticket and staff notification | "No phone call, no handwriting." |
| 8 | Order management | Move the order to accepted → preparing → ready → completed; take a payment at the POS | "Every step is recorded with who and when." |
| 9 | Table QR | Open a table QR link and place a table order | "Guests order from the table; the kitchen sees the table name." |
| 10 | Menu management | Edit a price, mark an item sold out, show it on the site | "Changes are live immediately." |
| 11 | Growth | Loyalty programme, a voucher, a promotion, a gift card | "Built-in tools to bring guests back." |
| 12 | Reports | Hub dashboard, a sales report, CSV export | "See what sells and when." |

**Notes:** demo staff PINs and accounts are listed in the demo setup notes, not in this document. Say clearly that delivery from the website, online card payment and automatic customer messages are not available today.

---

## 12. Competitive positioning

No claims are made about specific competitor products.

| Alternative | Where Dine In has verified advantages | Where more is needed |
|---|---|---|
| Manual phone ordering | Self-service ordering with rules and exact pricing; kitchen screen; records and reports | — |
| WhatsApp / chat ordering | Structured orders with options and totals; no retyping; customer history | Ordering inside WhatsApp itself **[Not yet]** |
| Social-media-only presence | Real menu, cart and ordering; own website and domain; SEO | Social posting tools **[Not yet]** |
| Generic restaurant website | Ordering, table QR, POS, KDS, loyalty and reports connected to the site | — |
| Third-party food marketplaces | Direct relationship, own brand and customer data; Uber Eats orders can still flow in | Discovery/marketplace audience, delivery logistics and online payment are not part of Dine In today |

---

## 13. Future vision: AI Restaurant Ordering Agent **[Not yet]**

*This section describes a planned future capability. It is not part of the current product. A small "What should I eat?" suggestion helper already exists and is the starting point.*

### The proposed experience

| Speaker | Example |
|---|---|
| Customer | "I want a spicy chicken burger." |
| AI | Finds matching dishes on this restaurant's live menu and shows them with prices. |
| Customer | "Add extra cheese and fries." |
| AI | Checks which extras exist for that burger and gets the exact price from the restaurant's own pricing system. |
| Customer | "Deliver it to my home." |
| AI | Collects the address and checks delivery is possible (requires delivery to be built first). |
| AI | Builds a draft order and shows a full summary: items, extras, price, tax, fees, time. |
| Customer | Reviews and presses **Confirm**. |
| System | Submits the order through the same ordering engine used by the website, POS and table QR. |

### Opportunities

- Conversational ordering at any hour the restaurant accepts orders.
- Personal suggestions based on past orders (with the customer's consent).
- Natural upselling ("Would you like fries with that?").
- Multi-language conversations.
- Answering "where is my order?" once order tracking exists.
- Less friction for guests who prefer typing to tapping.

### Safeguards in the design

- The AI never sets prices; the restaurant's system does.
- Nothing is ordered without the customer's explicit confirmation.
- Each restaurant's AI sees only that restaurant's menu and data.
- A "talk to staff" option is always available.

### What must be built first

A public price-quote function, enforcement of opening hours, delivery zones and fees (for delivery), online payment (for prepaid orders), customer status messages, and conversation storage. Details are in the technical readiness report (`RESTAURANT_SAAS_AI_READINESS.md`).

---

## 14. Business growth roadmap

Priorities are recommendations. No timelines, prices or revenue figures are implied.

### Existing verified capabilities (foundation)

Own website and domain, pickup and table QR ordering, POS and KDS, printing, menus with sizes and options, vouchers, promotions, loyalty, gift cards, reservations and waitlist, inventory, Uber Eats intake, around 50 reports, multi-language, roles and two-factor sign-in, subscriptions.

### Recommendations

| Recommendation | Business value | Technical dependencies | Priority | New development? |
|---|---|---|---|---|
| Enforce opening hours, holidays and "pause ordering" at checkout | Avoids orders when closed | Existing hours tables; checks in the ordering engine | High | Yes (small) |
| Bot check on website orders | Fewer fake orders | Turnstile already used on signup | High | Yes (small) |
| Customer order status messages (email/SMS/WhatsApp) | Fewer "where is my order?" calls | Notification channels already exist | High | Yes |
| Order tracking page | Better customer experience | Order status history exists | High | Yes |
| Online card payment for food orders | Prepaid orders, fewer no-shows | Payment gateway data structures exist but are unused | High | Yes (significant) |
| Delivery from the own website (zones, fees, addresses) | New order type on the own channel | Zone and address tables exist but are unused | Medium–High | Yes (significant) |
| Scheduled orders from the website | Pre-orders for busy times | POS already supports pick-up time | Medium | Yes |
| Line-level special instructions on the website | Fewer kitchen questions | Ordering engine already accepts them | Medium | Yes (small) |
| Allergen and dietary editing in the back office | Clearer information for guests | Data structure exists | Medium | Yes (small) |
| Email campaigns to subscribers and customers | Marketing reach | Consent flag and subscriber list exist; mail drivers exist | Medium | Yes |
| WhatsApp campaigns | Marketing in a popular channel | WhatsApp Cloud API driver exists; templates and consent needed | Medium | Yes |
| Customer segmentation | Targeted offers | Customer stats and order history exist | Medium | Yes |
| "Goes well with" suggestions | Larger baskets | Order history and option groups exist | Medium | Yes |
| Peak-time and promotion performance reports | Better staffing and offers | Order timestamps and redemptions exist | Medium | Yes (reports) |
| Birthday / win-back loyalty automations | More repeat visits | Loyalty engine and messaging exist | Low–Medium | Yes |
| AI Restaurant Ordering Agent | Conversational ordering and upselling | All of the above + AI gateway, conversation storage | After the High items | Yes (significant) |

---

## 15. Technical overview (for technical readers)

| Area | Summary |
|---|---|
| Stack | Laravel 13 (PHP 8.4), MySQL 8, Filament 5 + Livewire 4 back offices, Blade + Alpine.js + Tailwind CSS 4 website, Vite build |
| Multi-tenancy | Single database; restaurant chosen by web address; every restaurant record carries a restaurant id; queries without an active restaurant fail instead of leaking data; database keys prevent cross-restaurant links |
| Ordering engine | One action (`PlaceOrder`) for website, table QR, POS and Uber Eats; prices, options, discounts and taxes recalculated on the server; duplicate-order protection |
| Modules | Core, catalog, orders, POS, floors, reservations, inventory, growth, delivery, reports, website; enabled by plan and per restaurant |
| Integrations | Stripe and PayPal (subscriptions), Uber Eats, Twilio SMS, WhatsApp Cloud API, Firebase push, SMTP, Anthropic (optional menu helper), Cloudflare Turnstile |
| Operations | Queue worker and scheduler required; nightly database backups; restaurant data export |
| Quality | Automated tests (Pest, Playwright browser checks, accessibility checks) and static analysis with a custom data-separation rule |

Full technical details: architecture audit, database map, order flow, API map, security audit and AI readiness reports in the same folder.

---

## 16. Conclusion

Dine In is already a broad restaurant platform: a branded ordering website, table QR ordering, a full point of sale, a kitchen screen, loyalty and gift cards, inventory, reservations and detailed reporting, with each restaurant's data kept separate. It is well suited today to restaurants that serve **pickup and dine-in** guests and want one connected system.

The most valuable next steps are the ones customers will notice first: **ordering only while open, order status messages, online payment and own-website delivery**. These build directly on data structures that already exist in the platform and prepare the ground for the planned **AI Restaurant Ordering Agent**.

---

*Document status: generated from code review on 7 December 2026. Product name taken from the application code ("Dine In"); confirm the official commercial name, logo and pricing before external distribution.*
