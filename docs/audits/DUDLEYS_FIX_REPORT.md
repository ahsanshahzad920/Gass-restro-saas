# Dudley's tenant — fix report

Tenant: Dudley's Sports Bar & Grill (tenant_id 4, branch 5, theme `sportsbar`),
http://dudleys.dinein.localhost:8000/ · Plan: **pro** (active).
Scope: the three confirmed defects. Test suite skipped at the user's request; no
screenshot/polish audit (see "Not done" below).

## 1. Empty `<img src>` in the home gallery section — FIXED

**Root cause.** The sports-bar home gallery section rendered a raw tag:

```blade
<img src="{{ $photo->image('thumb') }}" ...>
```

`GalleryImage::image('thumb')` is `?string` and returns **null** when the `thumb`
conversion does not exist yet. Conversions are generated on the queue
(`QUEUE_CONNECTION=database`) and no worker is running, so a freshly-uploaded
photo has no `thumb` → `{{ null }}` renders `src=""` → the browser resolves the
empty src to the page URL and requests it. The full gallery **page**
(`resources/views/website/pages/gallery.blade.php`) already used the safe shared
partial `website.partials.img`; the home **section** did not.

**Fix.** The section now uses the same partial, which renders a placeholder plate
SVG when the URL is null instead of an empty `<img>`:

```blade
@include('website.partials.img', ['src' => $photo->image('thumb'), 'alt' => (string) $photo->caption, 'class' => 'w-full transition hover:scale-[1.03]', 'w' => 480, 'h' => 480])
```

**Not a bug:** the lightbox `<img :src="open?.src">` is a correct Alpine binding
inside a hidden (`x-show="open"`, `x-cloak`) dialog; with `open: null` it sets no
src and makes no request. (A `src="..."` grep drops the leading `:`, which can
look like a literal attribute — it isn't.)

**Verified.** After `view:clear`, the Dudley home page has **no empty src**
anywhere; every gallery thumb serves 200 from `/storage/tenants/4/...`.
`/storage/does-not-exist.png` → **404** (not 403), as required.

## 2. `GET /site/assistant` → 404 — EXPECTED (plan gating); needs a manual plan change

**Root cause (not a code bug).** The route is behind `module:assistant`
→ `EnsureModuleEnabled` → `TenantModules::enabled()`. The assistant manifest
(`app/Modules/Assistant/module.php`) sets no explicit `feature`, so it defaults to
`module.assistant` (`Module::fromManifest`). **No plan grants `module.assistant`:**

| Plan | Grants `module.assistant`? |
|------|----------------------------|
| starter, growth, **pro** | No |
| demo-all | Yes (via `"*": true` wildcard) |

Dudley's is on **pro**, so the module is correctly off and the route correctly
404s. `EnsureModuleEnabled` is working as designed and was **not** weakened.

**The floating button on the site is a different feature.** It is the
**concierge** ("What should I eat?"), which posts to `POST /api/v1/concierge`
(`ConciergeController`) — a standalone website feature with a rule-based fallback,
**not** the gated assistant module. It is not behind any module gate and works:
it returns **200** and honestly labels replies `"source":"rules"`. There is **no
assistant-module button rendered on the website**, so nothing 404s from the UI and
there is nothing to hide (task item 2b does not apply as written).

**Manual step to enable the assistant for Dudley's (your call):**
- Add `module.assistant` to the **pro** plan's features in Platform → Plans
  (affects every pro tenant), **or**
- Move Dudley's subscription to the **demo-all** plan (wildcard grants everything).

After that, the owner toggle must also be on (default on when entitled; core check
in `TenantModules::map()`), and the module requires `website` + `orders` — both
already granted by pro.

**Provider.** `config/assistant.php` selects `anthropic` when `ANTHROPIC_API_KEY`
is set, otherwise `fake`. **No key is set in `.env`**, so the **FakeProvider** is
in use and the real Anthropic round-trip was **NOT** tested. Default model
`claude-haiku-5-5` is a valid Anthropic ID and is left unchanged. The key is read
only from env; it was never printed or logged.

## 3. Error leakage in site JSON responses — CONFIG fix

**Finding.** The stack traces and `D:\Gaas-software\...` paths appear only because
local `.env` has `APP_DEBUG=true`. Laravel returns a generic `{"message": ...}`
for JSON errors whenever `app.debug` is false (and the handler in
`bootstrap/app.php` already branches on `! config('app.debug')` for the branded
500 page). So with debug off, site/* JSON is already generic — no handler change
needed. The task says to keep debug on for local dev, so local `.env` is left as
`APP_DEBUG=true`.

**Fix.** `.env.example` shipped `APP_DEBUG=true` — a deploy footgun (a fresh
deploy copying it would leak). Changed to **`APP_DEBUG=false`** (production-safe
default). Note: `.env.example` still has `APP_ENV=local`; flip to `production` on
real deploys.

## Files changed
- `resources/themes/sportsbar/sections/gallery.blade.php` — use the safe `website.partials.img` partial for gallery thumbs.
- `.env.example` — `APP_DEBUG=false`.

No new dependencies. No migrations. No DB data changed. Nothing committed or pushed.

## Real provider vs FakeProvider
FakeProvider only (no `ANTHROPIC_API_KEY`). No real AI round-trip was performed or
claimed.

## Pages checked (network)
- `/` (central) → 200; `/login` → 200.
- Dudley's `/` (Host: dudleys.dinein.localhost) → 200; all gallery thumbs 200; no empty src.
- `/storage/does-not-exist.png` → 404.
- `POST /api/v1/concierge` → 200 (`source: rules`).
- `GET /site/assistant` → 404 (expected; see §2).

## Not done (out of the "minimum tokens, manual testing" scope)
- The full desktop-1440 / mobile-390 screenshot audit across every customer route,
  and the assistant-widget polish (that phase depends on the module being enabled).
- Automated test suite (skipped at user request).
- Security/isolation cross-tenant tests (manual).

Say the word to proceed with the screenshot audit or to enable the assistant
module and trace a live message end to end.
