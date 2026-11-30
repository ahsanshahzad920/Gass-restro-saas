# Progress

Next session: read this file and DECISIONS.md, then continue from the first unticked module.

- [x] W1 Foundation (tag `w1`)
- [x] W2 Menu & Catalog (tag `w2`): menus with branches, channels (online/POS) and hours incl. past midnight; categories with images and drag order; products with translations, photo, price/was/cost, tax, sizes, option groups, branch limits, sold-out-until-end-of-business-day; option groups with min/max and extra prices. Export: products. Demo: African menu, two menus.
- [x] W3 Floor & Tables (tag `w3`): floors, zones, tables (seats, shape, status, QR code with download and renew), merges with split, time blocks. A QR code opens /t/{token} on the restaurant site, which lands on /order for that table (read-only menu until W5 adds ordering). Floor plan positions are stored but there is no drag editor yet.
- [x] W4 Orders & Payments (tag `w4`): PlaceOrder (server-side prices, options rules, discounts spread before tax, GST snapshots per line and per order, daily number + reference, idempotency), status steps with history and events, payments (cash/card/online, split, idempotent by reference) and refunds with reasons, Orders/Payments/Reasons screens, daily finances with day close and cash variance. Exports: orders, payments. Demo: reason codes, tables, four orders.
- [x] W5 Point of Sale + KDS (tag `w5`): registers, sessions with float/count/variance and X/Z reports, cash in/out with reasons; POS page (staff tile + PIN with the W1 lock, menu by category/search, options and sizes, dine-in/takeaway/delivery, table, send to kitchen, split payment cash/card with change); KDS page (tabs with counts, station filter, item start/ready, bump, late after N minutes, sound cue, polls every 5 s); table QR and website ordering into the KDS; private broadcast channel per branch. Demo PINs: owner 1111, manager 2222, cashier 3333, kitchen 4444.
- [ ] W6 Inventory
- [ ] W7 Reservations
- [ ] W8 Customers & Growth
- [ ] W9 Delivery, Reports, Hub
- [ ] W10 Administration
