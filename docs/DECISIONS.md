# Decisions

Small choices made while building, so nobody has to guess later. Newest last.

- W2–W10 modules are not core: a restaurant needs a plan that includes them. `DemoSeeder` gives Baobab Table a "Demo (all modules)" plan; tests use `withAllModules()`.
- POS and KDS are full-width pages inside the restaurant panel, so they reuse its sign-in, tenancy and permissions. They do not load Filament's sidebar chrome on small screens.
- Live updates: events broadcast on private `tenant.{id}.branch.{id}.*` channels. Reverb is optional; without it POS and KDS poll every 5 seconds.
- Products are sold at every branch unless some are ticked; the per-branch price override in branch_menu_item is not edited yet.
- Sold out lasts until the main branch's business day ends.
- Zones are the existing dining areas, now linked to a floor. A drag-and-drop floor plan editor is left for later; tables already store x/y.
- Orders keep the Phase 1 rule total + discount = subtotal + tax_minor + fees + tip. With GST included, tax sits in tax_included_minor and tax_minor is 0; reports add both.
- Order discounts are spread over the lines before tax, so GST is charged on what the guest actually pays.
- An order has a lifetime number (unique per restaurant), a daily number per branch (#08, resets at the business day cutoff) and a reference (ORD-XXXXXXXXXX).
- Card payments are recorded from the restaurant's own terminal (no card data touches Dine In). Online payment is recorded as 'online'; gateways come later behind the same TakePayment action.
- Live updates poll every 5 s on the KDS and every 15 s on the orders list. Events also broadcast on private channels (routes/channels.php), so installing Reverb later only needs Echo on the page.
- Online and table orders are paid at the counter for now; the POS picks them up under "Take payment".
- Recipes and purchases use the ingredient's own unit. Units store conversions for reference; converting purchase units automatically is left for later.
- Sales always deduct stock, even below zero; the negative-stock setting only blocks manual changes and transfers.
- Waitlist "Table ready" only records the time until the SMS/WhatsApp drivers exist; staff call or wave the guest over.
- Discounts, vouchers and promotions share the coupons table (kind = manual, voucher, promotion). Manual and promotion rows get an internal code because the column is unique and required.
- One coupon per order (a manual discount, otherwise the better of the voucher and the best promotion) plus at most one loyalty reward.
- Points are earned on completed orders at 1 point per currency unit times the tier multiplier, on the total less tips and refunds. Gift cards are a payment method, not a discount.
- Uber Eats is built against its documented API, but no partner credentials exist yet: the live driver is untested against the real service. The fake driver uses the same payloads and signatures.
- Report CSVs download straight away (they are small); table exports still run queued.
- Restaurant "database backups" are the owner's full data export (zip of every table, secrets left out). Raw database dumps are platform-only and never downloadable by a restaurant, because one database holds every restaurant.
- The library stores uploads on the restaurant's site record (collection "library"), so they count towards the same storage limit.
- POS redesign: the till is a full-screen page (Filament base layout, no sidebar). Layout and flow follow the brief; colours, fonts and icons are ours (tokens, Lucide).
- Order type tabs are Dine in, Takeaway and Delivery: the order model has three types, so a separate Pick-up tab would duplicate Takeaway.
- Held orders are parked in the session of that device, not in the database; they show under Orders until resumed.
- An open order loaded from Tables or Orders is shown read-only with Pay and Cancel; adding dishes to an order already sent is left for later.
- Split payment is by amount (pay part, then the rest with any method). Split by item, Assign waiter and the customer-facing second screen are not built yet, so their buttons are hidden.
- Receipts print from the browser (Tax invoice, ABN, GST included) after full payment; ESC/POS printers come with the printing work.
- Dashboard widgets are drawn on the server with the existing chart components (bars, split, lists, KPI tiles); drag and drop uses plain HTML5 drag events, so no new JavaScript library. "Sales performance" shows this period against the previous one as bars; the order count is in the Total orders tile.
- Dashboard layouts are saved per person per restaurant per dashboard; widgets added later appear hidden at the end of the list.
- The stock movement chart shows value (quantity × unit cost) so grams, litres and pieces can share one chart.
- Gift card "recharge" is a positive balance change; "expired" counts cards whose status is expired.
- Rewards are redeemed into gifts first (points are spent then); applying a gift at the till uses it. A voucher-code reward is a fixed amount off with its own code on the gift; a tier upgrade applies at once and is recorded as a used gift.
- Loyalty promotions: the highest multiplier wins (they do not stack); category boost adds points for the category's share of the order; bonus and new-member points are added per order.
- Reports live on six group pages with a report picker instead of ~50 separate menu items. Reports that read timestamps (gift cards, loyalty, stock, cash) use calendar days in the same range; order reports use business days.
- Printers are reached through a print agent on the branch network (a browser or server cannot reach a LAN printer). The agent polls the API; jobs are plain text laid out for 58/80 mm and the agent turns them into ESC/POS. Without printers nothing is queued and the POS prints through the browser.
- FCM uses the HTTP v1 API with an OAuth access token pasted in; turning a service-account key into tokens automatically is left for later.
- A text to a guest goes by WhatsApp when it is on, otherwise SMS.
- Database restore exists only on the platform admin side: one database holds every restaurant, so an owner can never restore it. Restore needs the super admin's password, typing RESTORE, a matching SHA-256, and makes a safety backup first; it pipes the dump into the mysql client.
- "Pick-up" is a new order type (collection) with an optional pickup time; "Takeaway" stays the existing pickup type for orders collected straight away.
- Adding dishes to a sent order creates a new round (batch) shown as its own kitchen ticket; an order that was Ready goes back to Preparing; a paid order becomes unpaid for the difference.
- The customer display reads the till's state from the cache every second (no socket needed); broadcasting stays optional.
- Split by item fills the amount from the ticked items; it does not track which items were paid.
- Multi-currency: currencies are a config list (config/currencies.php). One currency per restaurant, never converted; it locks after the first order. Symbol position, decimal places ("Automatic" = 2 for dollars, 0 for rupees), thousands separator and "Show currency code" (A$/US$/C$) are restaurant settings on Languages and region.
- Fewer decimal places only change what is shown (rounded half up); amounts stay in integer minor units, so totals and tax never change.
- Exports, reports and loyalty maths convert minor units with the currency's own exponent instead of dividing by 100.
- Tax names stay free text on each tax (GST, Sales tax) and do not follow the currency. A new restaurant starts in USD, or in its country's currency once a country is set and before any order.

## Post-P8 fixes (2026-12-01)
- Split by item: each payment stores the lines it covers in `meta.items` (order item id => qty). A line can't be paid twice; the amount for chosen lines is their share of the line total (discounts and inclusive tax already in it). Refunds (partial or full) return money but leave the payment row Paid: lines stay paid and the amount due does not rise; the order's payment status shows Partially refunded / Refunded.
- Balance due: an order with a payment can't be Completed while paid < total − refunded. The POS shows "Balance due" on the order card, the open-orders list and the Pay button. The payments report and daily finance already count every paid payment by order business date, which a test now covers.
- FCM: the owner uploads the service-account JSON (stored in the encrypted channel config, never sent back to the page). The driver signs an RS256 JWT, gets an OAuth token and caches it until 5 minutes before expiry. The pasted access token is gone.
- Print agent: /print-agent is a dependency-free Node 18+ CLI. It polls with the bearer token, sends ESC/POS over raw TCP (port 9100), makes 3 tries with backoff per job, then reports done or failed. It backs off on server errors and exits when the token is rejected. Network printers only.
- DemoSeeder throws in production. Demo passwords and the demo agent token come only from DemoSeeder.
- Customer display: Alpine 2s interval that stops when the tab is hidden and refreshes right away when it is visible again (replaces wire:poll.1s).
- `backups:verify {file}`: imports into a temporary `<db>_test_verify_xxxxxx` database (inside the app user's grant), compares tables and row counts with the live database, and always drops it. `DB_DUMP_PATH` sets the mysql/mysqldump folder. VerifyBackup is allow-listed for raw queries (platform-only, reads no tenant data into the app).

## Restaurant website with themes (T1–T6, 2026-12-01)
- Reused what existed: `tenant_sites` (one row per restaurant) gained theme_key, branding, settings and content_version. `tenant_pages`, `gallery_images` and `contact_messages` are reused. Custom domains already resolve through the verified `domains` table (HostResolver), so no `custom_domain` column was added.
- The platform CMS tables (posts, faqs, testimonials, newsletter_subscribers) belong to the marketing site. Restaurant content gets its own tenant-scoped tables: `site_blocks` (hero, promo, testimonial, team and faq, all in one typed table), `site_posts`, `site_post_categories` and `site_subscribers`.
- Themes live in resources/themes/{key}/ with theme.json, layouts/app.blade.php, sections/*, partials/* and assets/theme.{css,js}. ThemeRegistry globs the folders and registers the view namespace `theme-{key}`. vite.config.js globs the asset entries, so a 4th theme needs no core change.
- Each section resolves to `theme-{key}::sections.x` when the theme has that file, otherwise to the shared `website.sections.x`. A theme overrides only the sections whose layout differs; the shared ones are styled through `--ws-*` variables and the theme CSS.
- Content is shared and design is per theme. Section order, visibility and per-language headings are one list in tenant_sites.sections. Sections a theme doesn't support stay saved but hidden, labelled "Not used by this theme" in admin.
- Branding uses theme defaults plus the restaurant's primary, accent and background colours and its fonts (a fixed list of 8 Google Fonts). BrandPalette builds the readable on-colour tokens, so dark text lands on light colours and light text on dark ones, and the existing app components (order page, login) match the theme.
- When the website is on, the online order, login and account pages use the active theme's layout (x-layouts.site switches). Add to cart links to /menu/{default}?add={id}, which opens the existing options modal, so there is no second cart.
- Staff preview uses a one-hour signed link (`?preview_theme=key&signature=…`) made only in the admin. Without a valid signature, preview_theme is ignored.
- Page cache: guest GET pages only, keyed by tenant, content_version, theme, locale and URI, kept 10 minutes. Any save of site content, catalog or settings bumps content_version, so old pages are never read again.
- Website forms (reservation, contact, newsletter, call waiter) post to /site/* without a CSRF token because the pages are cached HTML. They are anonymous, throttled at 10 per minute, and have a honeypot field.
- When the website is off, its pages redirect to the default online menu (/menu/{slug}, else /order) and robots.txt disallows everything.
- The site language comes from ?lang= (one of the content languages) and is kept in the session (SetSiteLocale in the tenant group). Arabic and Urdu switch dir="rtl", and the CSS uses logical properties.
- Masala (T2): the theme overrides only its layout and a split hero (brush clip-path frame, dashed ring). Everything else is shared sections styled in theme.css: accent top bar, white header with bell, round category photos, torn-edge about photo, pill buttons, accent and dark promo banners, dark brown footer. Product cards gained optional spice level (0–3 chillies), veg/non-veg dot, Halal badge and "serves N", added to the product form under "Website extras".
- Size budgets (built, gzip): Masala CSS 7.1 kB (2.3 kB), JS 2.4 kB (1.1 kB). Budget per theme: CSS ≤ 12 kB raw and JS ≤ 4 kB raw on top of the shared app.css. The shared website.js is about 2 kB and is bundled into each theme entry.
- Scoop (T3): overrides the layout, header, hero, categories and special_offers. The hero is a centred italic serif headline with five treats framed as scallop, star, blob and arch (CSS clip-path or border-radius) and a 6 s float animation that is off under prefers-reduced-motion, closed by an SVG drip filled with the page colour. The chocolate colour is the theme's ink colour, so branding still applies. Dessert cards show flavour and topping chips (variation and add-on names) and the optional "contains" note. The promo countdown runs to the banner's end date.
- Budgets after T3 (built): Scoop CSS 7.2 kB (2.3 kB gzip). With two or more themes, Vite moves the shared website.js (≈2.4 kB) into a common chunk and each theme's JS entry is about 0.03 kB.
- Bite (T4): overrides the layout, top_bar (email, phone, socials, language, login, cart), header (uppercase nav, today's opening time with a clock, solid Reservation button), hero (full-width product slider with round arrows; Add to cart opens the existing options modal) and categories (square white cards). It reuses the shared list-style product tabs (variant tabs=list), the special-offers panel, team, testimonials, blog, the reservation form with map, and the footer with newsletter (variant footer=newsletter). "Call waiter" shows only when the page has a ?table={qr_token} that matches a real table. It posts to /site/call-waiter, which sends owners, managers and waiters a bell notification naming the table.
- Product ratings show the average of approved reviews only. Budgets after T4: Bite CSS 6.7 kB (2.2 kB gzip). All three themes are under the 12 kB raw CSS budget.
