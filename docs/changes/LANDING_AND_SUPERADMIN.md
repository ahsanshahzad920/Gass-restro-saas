# Dudley's landing-page polish + super-admin 403

Tenant: Dudley's (tenant 4, sportsbar theme) · site http://dudleys.dinein.localhost:8000/ ·
owner panel /manage/dudleys · super admin /admin.
Tests not run (per request); screenshots are manual (headless env). Nothing committed.

## PART A

### 1. Menu hidden while closed — FIXED
Root cause: `OnlineOrderPage::categories()` used `Menu::openAt()`, which filters menus by their hours,
so when closed it returned nothing → no categories/items → only "We are closed".
Fix:
- `Menu::openAt()` split into `Menu::forChannel()` (all active menus, ignoring hours) + the hours filter.
- `categories()`/`items()` now use `forChannel()` → the full menu is always browsable.
- New `OnlineOrderPage::orderingOpen()` (from `Hours::state`) gates ordering: `add()`, `addQty()` and
  `confirmItem()` abort 422 with a friendly message when closed; the page shows a `.mp-closed` banner
  with the next opening time; `menu-card` got a `closed` prop that renders a disabled **"Opens later"**
  instead of add-to-cart. Home "special dishes" add buttons route to /menu and hit the same guard.
Verified: `/menu` while closed renders 12 dish cards, 12 "Opens later" buttons, the closed banner, and
no dead-end empty state. Files: `app/Models/Menu.php`, `app/Livewire/Site/OnlineOrderPage.php`,
`resources/views/livewire/site/online-order-page.blade.php`, `resources/views/components/site/menu-card.blade.php`,
`resources/css/website-menu.css`.

### 2. "Our special dishes" led with photo-less appetizers — FIXED
Root cause: `Catalog::featured()` fell back to the first items in sort order when nothing was flagged
featured. Fix: within the chosen set (featured flag if any, else all), prefer items **with a photo**;
only fall back to photo-less ones to reach the limit. The `is_featured` flag already exists (no
migration). File: `app/Support/Website/Catalog.php`. (Dudley has 13 photo'd items of 75, so the row now
leads with those.)

### 3. Category tiles showed letters — FIXED
`categories.blade.php` now falls back to the first in-category product photo
(`$catalog->inCategory(...)->map->photoUrl()->filter()->first()`) before the letter tile. The letter
tile remains only as a last resort (categories where no product has a photo).

### 4. "On tap" showed a fallback line when empty — FIXED
`drinks.blade.php` now hides the whole section when there are no taps (follows the "empty section hides
itself" rule); verified the band is gone on Dudley's home.

### 5. Parties/Catering empty dark boxes — FIXED
`catering.blade.php`: when a card has no uploaded image it renders a compact `ws-card` text card
(eyebrow + title + text) instead of a tall empty image box. (Dudley has 0 party/catering images.)

### 6. Sections upload — already working; test noted
`WebsiteSections::upload()` validates by real content type (`getimagesize`), copies under the true
extension, stores to the collection, trims to the slot max, resets the slot and reports success/failure
— it works (Dudley's hero saved fine; party/catering simply were never uploaded, now handled by #5).
An existing `SectionImageUploadTest` already covers hero/hero_poster/party_image/catering_image/TV wall,
but it errors with `Undefined property: UploadedFile::$name` because its `picture()` helper builds a
plain `new UploadedFile` instead of a Livewire fake (the harness reads `->name`). That is a test-only
issue, not a product bug. Left for you: switch `picture()` to `UploadedFile::fake()->image(...)` (or
Livewire's file helper) so the suite passes; no product change needed.

### 7. Events: no-schedule card badged "tonight" — FIXED (schedule); image needs approval
`SectionItems::isToday()` returned true for a row with no date and no days (empty days meant "any day"),
so an unscheduled Karaoke card showed as tonight. Now a row with no date **and** no days is never
"today". Per-event images: the event rows are JSON section items with no media backing, so an optional
image per event needs a new media collection + migration — **not done** (awaiting your approval).

### 8. White logo looks like a box on the dark header — FIXED (fallback) + enhancement proposed
Added a deliberate light rounded pill behind `.ws-sportsbar .sh-logo` so a white-background logo reads
as designed. Proposed (not built): an optional "Logo for dark backgrounds" upload in Website → theme,
used by dark themes when set (needs a new `logo_dark` media collection + a field; say the word).

### 9. Hero "3D scene" looked like a blurry gradient — FIXED (guidance)
Added helper text to the "Hero shows" field (Website → Appearance) explaining that "3D scene" uses the
photo only as a fallback and to pick "Image only" when a real hero photo is uploaded. (A smart default
that flips to "Image only" on upload is possible but would change saved behavior; left as guidance.)

### 10. Conversions need a worker to show — FIXED
`MenuItem::photoUrl()` and `MenuCategory::photoUrl()` returned the conversion URL even when it was not
generated (404 without a queue worker). They now serve the original until the `card` conversion exists.
(Website hero/section images already had this fallback.) No config change; works with any queue setting.

Verify manually at 1440 and 390: home and /menu, zero broken images, no console errors, no horizontal
scroll; open/closed states on /menu.

## PART B — super admin

### Bare 403 on /manage/{tenant} as platform admin — FIXED
Root cause: a platform admin has no membership, so Filament's `canAccessPanel('restaurant')` is false →
bare 403. Added an exception renderer (`bootstrap/app.php`): a 403 on a `manage/*` URL for a user with a
platform role now returns a clear page (`resources/views/errors/platform-restaurant.blade.php`) that
explains the situation and links to that tenant's `/admin/tenants/{ulid}` page, where the existing
"Sign in as owner" action (reason + password, fully logged) starts impersonation. Authorization is not
bypassed — impersonation stays the only way in.

### /admin audit — needs a browser (manual)
A full visual audit of every /admin page (desktop + mobile, console errors, failed requests, broken
images, empty states, N+1 on tables) needs an authenticated super-admin browser session, which this
headless environment can't drive. Suggested checklist when you run it: Tenants/Users/Plans/Subscriptions
list pages (watch for N+1 — eager-load relations shown in columns), empty states on fresh installs,
and any table without pagination. I can fix specific issues once you point to them or share screenshots.

## Files changed
Part A: `app/Models/Menu.php`, `app/Livewire/Site/OnlineOrderPage.php`, `app/Support/Website/Catalog.php`,
`app/Support/Website/SectionItems.php`, `app/Models/MenuItem.php`, `app/Models/MenuCategory.php`,
`app/Filament/Restaurant/Pages/WebsiteAppearance.php`, `resources/views/livewire/site/online-order-page.blade.php`,
`resources/views/components/site/menu-card.blade.php`, `resources/css/website-menu.css`,
`resources/themes/sportsbar/sections/{categories,drinks,catering}.blade.php`,
`resources/themes/sportsbar/assets/theme.css`.
Part B: `bootstrap/app.php`, `resources/views/errors/platform-restaurant.blade.php`.

No migrations. No new dependencies. Pricing/checkout/order logic untouched.

## Left for you
- #6 test helper (`UploadedFile::fake()`), #7 per-event image (migration — approve first),
  #8 optional dark-logo field, #9 auto-default on upload, and the /admin visual audit.
