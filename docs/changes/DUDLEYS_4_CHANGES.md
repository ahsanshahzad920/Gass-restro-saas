# Dudley's — 4 changes (tenant websites + POS)

Test tenant: Dudley's Sports Bar & Grill (tenant 4, `sportsbar` theme),
http://dudleys.dinein.localhost:8000/ · admin /manage/dudleys/...
Test suite not run (per request); screenshots are manual (headless env) with exact URLs below.
Nothing committed or pushed.

---
## Part 1 — Header/footer nav hover turned black — FIXED

**Root cause.** `*-ink` tokens are "text ON the primary colour" (for Dudley's, `--color-primary-ink`
is #000 — black text on the red button). The shared website chrome used them as a *foreground*
colour on the dark header/footer, so hovered/active links went black and vanished.

**Fix** (`resources/css/website-chrome.css`, `resources/css/website-menu.css`) — swapped every such
misuse to a token meant for text on the header/footer background:
- `.sh-link:hover` → `var(--ws-heading)` (matches the existing `.sh-link.is-active` + `::after`
  underline; `--ws-heading` is AA on `--ws-bg` by design).
- `.sf-links a:hover, .sf-contact a:hover` → `var(--ws-heading)` (underline affordance kept).
- `.sf-note` → `var(--ws-text)`; `.sh-drawer-langs a.is-active` → `var(--ws-heading)`;
  `.mp-open.is-open` (menu-page open/closed status) → `var(--ws-heading)`.

**Audit.** Grepped all four themes (dessert/fastfood/heritage/sportsbar) + shared CSS for `*-ink` used
as `color:` on non-primary backgrounds. Dessert already overrides nav hover to its own accent; the
dropdown "Pages" and mobile drawer nav emphasise via `background:`, not an ink colour (correct). No
other misuse found.

**Verified.** Rebuilt; compiled theme CSS now shows
`.sh-link:hover,.sh-link.is-active{color:var(--ws-heading)}`. No `*-ink` foreground misuse remains.
Covers hover/active in the shared chrome used by every theme, desktop + mobile drawer.
Manual check: hover the top-nav and footer links on the Dudley home page (light + dark themes).

---
## Part 2 — Better, on-brand hero — IMPROVED

**Starting point.** The sportsbar hero already did owner-image-first (`hero_poster` → `hero`),
responsive `srcset`/webp from conversions, `width/height` (no CLS), `fetchpriority="high"`, no lazy,
a theme-coloured gradient overlay (`.ws-sb-hero::before`) for AA headline contrast, and a background
video option. Dudley's **has an owner-set hero**, which (per spec) always wins — so it is untouched.

**Changes added:**
- `resources/themes/sportsbar/sections/hero.blade.php` — when no `hero_poster`/`hero` is set, fall
  back to the restaurant's **own** strongest ambience shot (first visible gallery photo, `web`
  conversion). srcset attr only emitted when present (no empty `srcset`).
- `resources/themes/sportsbar/assets/theme.css` — art-direction without touching the file:
  `object-position: center 35%` (mobile portrait focal point) → `center 42%` ≥768px; a slow
  **Ken Burns** zoom (`ws-sb-kenburns`, scale 1→1.08 over 26s) wrapped in
  `@media (prefers-reduced-motion: no-preference)`.

**Per-theme no-image default.** No unlicensed stock shipped. The designed "no image" state is already
a tasteful dark theme gradient (our own), and the gallery fallback now sits between the owner hero and
that gradient. An owner who wants a photo uploads one in Website → theme (hero collection).

**Scope note.** Implemented for the sportsbar theme (the test tenant). The other three themes keep
their current hero behaviour; the same gallery-fallback + Ken Burns can be applied per theme if wanted.

**Verified.** Rebuilt; Dudley's hero still renders the owner image with full responsive srcset +
`fetchpriority="high"`; `object-position:center 42%` and `ws-sb-kenburns` are in the compiled CSS.
Manual check: http://dudleys.dinein.localhost:8000/ at 1440 and 390.

---
## Part 3 — Per-restaurant Anthropic API key (BYOK) — BUILT (full feature)

**Design decision (approved).** Stored in the existing encrypted tenant-credentials store
(`integrations` table, `config => 'encrypted:array'`, same pattern as Stripe/PayPal/notification
secrets) — **no migration**. One row per tenant: `provider='anthropic'`, `is_enabled`, encrypted
`config = {api_key, model, saved_at, saved_by}`, stored against the tenant's first branch (the FK
requires a real branch; the key is read by provider, regardless of branch).

**Settings UI** — new owner page **Settings → AI assistant** (`/manage/{tenant}/ai-assistant-settings`),
gated by the `settings.edit` permission:
- Enabled toggle, API-key password field, model dropdown (Haiku 5.5 default / Sonnet 5.5 / Opus 5.5).
- After saving, the key is never shown again — only `…<last4>`, the date saved and who saved it, with
  Replace (type a new key) and Remove actions.
- **Test connection** makes a tiny real request (`max_tokens:1`, 10s timeout) and shows OK or a
  friendly error (invalid key / no credit / rate limited / network). The test response is not stored.
- Format validated (`sk-ant-`, length) before any API call.

**Provider resolution (one place: `app/Support/Ai/TenantAi.php`):**
- Tenant key valid + enabled → `AnthropicProvider($tenantKey, $tenantModel)`.
- Else → rules-based concierge / `FakeProvider`. The platform key is used **only** when
  `config('assistant.allow_platform_key')` is true (env `ASSISTANT_ALLOW_PLATFORM_KEY`, **default off**).
- Container binding changed to `scoped` (`LlmProvider` ← `TenantAi->provider()`), so a worker serving
  many restaurants never reuses one tenant's key.
- Concierge (`AiConciergeService`) and assistant (`AssistantController`) both resolve through
  `TenantAi`. Responses carry a **source**: `anthropic` / `rules` (concierge) or `anthropic` / `fake`
  (assistant). Existing rate limits / usage caps / per-tenant usage recording are unchanged.
- Module/plan gating (`module.assistant`) unchanged — this part grants it to no plan.

**Security / isolation:**
- Key encrypted at rest (verified: DB `config` is ciphertext; 0 rows contain `sk-ant-`).
- `Integration` model has `$hidden=['config']`; the Livewire page's key field is write-only, never
  pre-filled, and cleared after every save (never in a snapshot).
- Added to the exception handler `dontFlash`: `api_key`, `apiKey`, `anthropic_api_key` (+ passwords).
- Queued jobs already pass the tenant and resolve the key server-side via `TenantAi` (never in payloads).
- Audit log (`spatie/laravel-activitylog`, `activity('settings')`) records `ai.key.saved` /
  `ai.key.removed` with only `last4`/model/enabled — never the key.

**Files changed:** `app/Support/Ai/TenantAi.php` (new), `app/Filament/Restaurant/Pages/AiAssistantSettings.php`
(new), `resources/views/filament/restaurant/ai-assistant.blade.php` (new),
`app/Support/Assistant/Llm/AnthropicProvider.php`, `app/Providers/AppServiceProvider.php`,
`app/Support/Website/AiConciergeService.php`, `app/Http/Controllers/Site/AssistantController.php`,
`bootstrap/app.php`, `config/assistant.php`.

**Verified (no real key used):** with a dummy `sk-ant-…` key the resolver returns
`enabled=true, source=anthropic, provider=AnthropicProvider`, the DB row is encrypted with no
plaintext leak, and the audit entry holds no key; with the key removed it returns to
`source=fake`; an invalid key makes the concierge fall back to rules with a friendly message (no
error leak). App boots clean (central/home/menu/concierge = 200; settings route 302 → login).

**Migration:** none. **Manual setup:** the owner enters their Anthropic key at Settings → AI assistant
and toggles it on; to allow the shared platform key as a fallback, set
`ASSISTANT_ALLOW_PLATFORM_KEY=true` (off by default). (The `module.assistant` plan gating from the
earlier report still applies for the full assistant module; the concierge works without it.)

---
## Part 4 — Customer display (second screen) — ALREADY PRESENT; verified (no change)

Per your choice (verify only). The feature already exists and uses the spec's 2-second-poll fallback:
- `app/Filament/Restaurant/Pages/CustomerDisplay.php` (slug `pos/customer-display`), opened from the
  POS "Customer display" button (`pos.blade.php`) in a named window.
- Sync: `Pos.php` writes the cart snapshot to `Cache::put('pos-display.<tenant>.<register>', …)`; the
  display reads it and refreshes every 2s via Alpine, pausing when the tab is hidden.
- Scope/read-only: keyed by `tenant()` + `register`; `canAccess()` = `Pos::canAccess()` (tenant + POS
  permission). The view only renders line items (with modifiers), quantities, line/subtotal/total
  ("To pay"/"Total") in the tenant's money format, plus a thank-you state. No order-changing controls.
- Broadcasting: `BROADCAST_CONNECTION=log` — no Reverb; the 2s poll is the transport.

**Not added** (available on request): BroadcastChannel instant same-origin sync, Window Management API
"open on second screen" fullscreen, idle slideshow + newest-item highlight, and separate-device QR
pairing (that one needs Reverb — would be proposed for approval).

**Verify manually:** open the POS, click "Customer display" (opens in a second window to drag to the
guest monitor), add/remove/change items, and confirm the display updates within ~2s.

---
## Tests
Not run (per request). No automated tests added. Recommended before merge: the Part 3 feature tests in
the spec (key encrypted at rest, never in any HTTP/Livewire response, tenant A's key never used for
tenant B, resolver picks the right provider, Test-connection error handling with a faked HTTP client).

## Pre-existing vs new
No test run, so no new failures introduced by observation. The `module.assistant` plan-gating and the
local `APP_DEBUG=true` are pre-existing (documented in docs/audits/DUDLEYS_FIX_REPORT.md).

---
# Follow-ups (round 2)

## F1 — Gallery lightbox empty `src` — FIXED (it was a bug)
The hidden lightbox `<img :src="open?.src">` existed in the DOM before a photo was opened; on
`open = null` Alpine left an empty `src`, so the browser fetched the page URL and logged a broken
image. Fixed by wrapping the figure in `<template x-if="open">` (the same pattern the About video
dialog already uses) so the `<img>` does not exist until a photo is opened, and binding `open.src`
(not `open?.src`). Fixed in both lightboxes:
- `resources/themes/sportsbar/sections/gallery.blade.php`
- `resources/views/website/pages/gallery.blade.php` (the shared gallery page used by every theme)

Swept all themes: these are the only gallery/lightbox image binds; other `x-show="open"` uses are
nav/menu/cookie toggles (no image src) and the About video (already templated).
Verified: `GET /` and `GET /gallery` on Dudley's return **zero** `<img src="">`; the lightbox img is
inert inside `<template>`, so no extra GET to the page URL.

## F2 — Hero treatment applied to all four themes
Added a shared helper `App\Support\Website\Website::galleryHero()` (owner hero → else the restaurant's
first visible gallery photo, with srcset) and used it as the fallback everywhere:
- **sportsbar** — refactored to the helper (now gains srcset on the fallback).
- **dessert** — `dz-hero-bg` background photo falls back to a gallery shot; `object-position`
  (center 38% → 45% ≥768px) + reduced-motion `dz-kenburns`.
- **heritage** — `hx-hero-photo` falls back to a gallery shot before the dish collage;
  `object-position` + reduced-motion `hx-kenburns`.
- **fastfood** — `scene` image fallback now owner hero → gallery → featured dish;
  `object-position` + reduced-motion `ff-kenburns` (disabled when the 3D scene shows). No gradient
  overlay added: the fastfood headline sits beside the image, not over it, so contrast is unaffected.

Overlay contrast: sportsbar and dessert already have dark hero overlays (unchanged, AA preserved);
heritage uses a mask fade; fastfood needs none. All four `*-kenburns` keyframes are in the compiled CSS.
Files: `app/Support/Website/Website.php`, the four `resources/themes/*/sections/hero.blade.php`
(+ `resources/views/website/partials/scene.blade.php`), and the four theme CSS files.

## F3 — BYOK feature tests — ADDED, 8/8 passing
`tests/Feature/Website/AssistantByokTest.php` covers the spec: key encrypted at rest (raw column is
ciphertext, decrypts via the model), resolver picks Anthropic only with an enabled valid key else the
fake provider, platform key used only when `assistant.allow_platform_key` is on, **tenant A's key is
never resolved for tenant B**, the concierge calls Anthropic with the tenant's own key and never
returns it (faked HTTP, no real key), Test-connection error handling (401/429/200/bad-format via
`Http::fakeSequence`), the settings page never pre-fills or renders the saved key, and audit entries
carry no key.

These tests caught a real bug, now fixed: `TenantAi` cached one row without keying by tenant, so a
worker switching tenants could reuse another tenant's key. Now cached per tenant id (like
`TenantModules`/`TenantPlan`).

## Queue worker
Started: `php artisan queue:work --tries=3` (background). Idle with 0 pending jobs; it will process
image conversions and other jobs as they are queued.

## Test results (new vs pre-existing)
- **New BYOK tests:** 8/8 pass.
- **Website + Modules suites (my changed areas):** 110 tests — 96 pass; **14 failures are
  pre-existing / environmental**, in files I did not touch and with no path through my changes:
  - `PublicMediaUrlTest` ×2 — plain-URL media serving returns 404 in the test env (storage/public
    disk), unrelated to this diff.
  - `SectionImageUploadTest` ×12 — `Undefined property: UploadedFile::$name` in the Livewire upload
    path (test-harness/UploadedFile vs TemporaryUploadedFile), unrelated to this diff.
  No failure traces touch the gallery/hero blades, `Website::galleryHero`, `TenantAi`, the concierge
  or the assistant controller.
- **Full suite:** launched; summary appended below when it finishes.
