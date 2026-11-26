# Design system

See it at `/styleguide`, and on real Filament parts at `/styleguide/panel/orders`. Both are open locally. Elsewhere only a super admin with two-factor sees them, and everyone else gets a 404.

## Tokens

| Layer | File | Who it affects |
|---|---|---|
| Base tokens, light and dark | `resources/css/tokens.css` | Dashboards, sign in, Filament |
| Template preset | `config/site-presets.php` | Public sites using that template |
| Restaurant choices | `tenant_sites.theme` | One public site |

`tokens.css` is the only place a dashboard colour is written. Tailwind, Filament (`FilamentPalette`), the styleguide and the contrast tests all read it.

Use semantic names (`bg-card`, `text-ink-soft`, `bg-primary`), not the raw scales. They change with the theme and with a restaurant's branding. Use `primary-ink` for coloured text and links, and `primary` for fills.

## Restaurant branding

A restaurant picks a main and an accent colour for its **public site only**. Dashboards never change.

1. `SaveSiteBranding` blocks anything that is not six hex digits.
2. `BrandPalette` builds the shades, hover, soft and text colours in OKLCH.
3. A colour that fails WCAG AA is darkened until it passes. Its hue stays, and the change is reported so the screen can show it.

Text reaches 4.5:1 and main-colour fills reach 3:1 on every surface. Tests run 164 colours against every preset. Themes are built when shown, so a later change of template stays readable.

## Templates

A template is a token preset plus its own Blade layouts. The preset sets fonts, corners, card style, shadow, surfaces and default colours. Add one to `config/site-presets.php`, and the tests check its contrast.

Restaurants choose Noto Nastaliq Urdu (default) or Vazirmatn for Urdu on their public site. Dashboards use Vazirmatn.

## Money

Use `MoneyFormat::for($tenant)` or `<x-money>`. Never write a currency symbol in a view. The browser uses the same rules through `forBrowser()`, and a test compares the two.

## Photos

`FocalPoint` keeps the part of a photo that matters in view. `<x-media.focal-editor>` edits it, and `SetFocalPoint` saves it. `<x-menu.card>` has two styles:

| Style | With a photo | Without a photo, or if it fails to load |
|---|---|---|
| `plate` | A circle around the focal point | A text card with no plate |
| `photo` | A photo on top. Photos under 500 px are not stretched | A text card |

## Components

Blade components live in `resources/views/components`: `ui`, `menu`, `orders`, `chart`, `nav`, `media` and `scenes`. Use `<x-ui.icon>` for icons. `<x-icon>` belongs to a Filament dependency.

Scripts are small modules that listen on the document, so they keep working after Livewire changes the page. They need no framework.

| Need | Use |
|---|---|
| A message | `window.dinein.toast(text, { tone })` |
| A new order | `document.dispatchEvent(new CustomEvent('order:new'))` |
| Act before the server answers | `<form data-optimistic="Done" data-failed="...">`, for actions that are safe to undo |
| Rows per screen | `<x-ui.density>` inside an area with `data-density` |

## Charts

`<x-chart.line>`, `<x-chart.bars>` and `<x-chart.split>` are drawn on the server as SVG and HTML. The script is fetched only on pages with a chart. Every chart has a table, which is also the source of its tooltip. Use at most four series, and the rest become "Other". The order of colours is fixed, because it was checked for colour blindness.

## Filament

Add `DineInTheme::make()` to a panel. It sets the stylesheet, palette, font, logo, icons, gauge and Ctrl+K.

Livewire posts to one shared address. Any new guard middleware must also be added to `Livewire::addPersistentMiddleware()` in `AppServiceProvider`.

## Checks

| Command | Checks |
|---|---|
| `composer check` | Style, static analysis, tests, contrast |
| `composer check:ui` | Build, size budgets, axe, content, keyboard, snapshots |
| `npx playwright test snapshots filament --update-snapshots` | Accepts intended visual changes. Look at each image first |

Snapshots are made on Windows with Edge. Other systems draw text differently, so run them there.

## Originality

The gauge, docket, plate card, illustrations, logo and bell sound are our own. Icons are Lucide (ISC). Fonts are Bricolage Grotesque, Figtree, Vazirmatn, Noto Nastaliq Urdu and Young Serif (OFL). Sample photos are CC0, listed in `public/images/samples/CREDITS.md`.
