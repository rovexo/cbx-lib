# Admin theming — the `--cb-*` token layer, light / dark / auto

> **Scope:** how the CBX backend decides its colour scheme and where its colours come from — the
> `data-bs-theme` anchor, `getAdminColorScheme()` per platform, the `--cb-*` token set, the vendor
> overrides, the rules custom admin CSS has to follow, and how the storefront picks its scheme · **Last reviewed:** 2026-12-16

The CBX backend follows a **light / dark / auto** colour scheme, and every colour in it comes from one
token layer: `assets/css/admin-theme.css`. This page is the reference for that layer. For the *other*
admin stylesheet mechanism — the per-host anti-bleed files that adapt CBX to each host's chrome — see
[`com_configbox_host_stylesheets.md`](com_configbox_host_stylesheets.md); host stylesheets **consume**
these tokens and do not define them.

---

## 1. The anchor: `data-bs-theme`

CBX's namespaced Bootstrap 5.3 uses the standard **`data-bs-theme="light|dark"`** colour-mode
attribute and defines its `--bs-*` variables per scheme. The `--cb-*` tokens hang off **the same
attribute**, so CBX's colours and Bootstrap's flip together rather than drifting apart.

The decision itself is pure CSS. Three cases cover everything:

| Situation | What sets the scheme |
|---|---|
| An ancestor carries `data-bs-theme="dark"` | The explicit-dark block applies |
| An ancestor carries `data-bs-theme="light"` | Nothing overrides the light defaults — and the OS fallback is suppressed |
| No attribute at all (**auto**) | `@media (prefers-color-scheme: dark)` applies the dark tokens |

The auto block is guarded as `:root:not([data-bs-theme="light"]) …:not([data-bs-theme="light"])`, so an
explicit light choice beats a dark OS. That mirrors Bootstrap's own media-query colour-mode strategy.

**A switch without a reload.** The stamps are written server-side, but a host can flip its scheme in
place: Atum's light/dark switch in the Joomla user menu rewrites `<html data-bs-theme>` and the
`userColorScheme` cookie without reloading. `configbox/admin` (`followColorSchemeSwitch`, bound once per
page) watches that attribute with a `MutationObserver`, rewrites every stamped `.cb-content` and
`.kenedo-popup` to the new value — unstamped ones are auto and follow by CSS already — and then
dispatches **`cbx:color-scheme-change`** on `document` (`detail.scheme`) for what CSS cannot restyle
(TinyMCE, see section 4). A view injected afterwards is stamped right by the server, from the rewritten
cookie. It watches the attribute, not Atum's `joomla:color-scheme-change` event, so any host that flips
`data-bs-theme` on `<html>` is followed.

## 2. How each platform resolves it — `getAdminColorScheme()`

`KenedoPlatform::getAdminColorScheme()` is the platform contract, and the answers differ because the
hosts differ:

| Host | Returns | Why |
|---|---|---|
| **Joomla** | the resolved scheme | The Atum admin template already stamps `data-bs-theme` on `<html>` from its own light/dark/auto setting, and CBX renders inside it — so it inherits for free. The method still reports the resolved value (an explicit `userColorScheme` cookie first, then the user's `colorScheme` profile parameter) for callers that need it server-side. |
| **WordPress** | `'light'` | The WP backend is light-only and gives no light/dark signal. Its admin colour schemes only restyle the menu, toolbar and accents; the content area CBX renders into stays light in all of them. |
| **Magento 2** | `'light'` | The Magento backend theme is light-only and has no dark mode. |
| **standalone** | `'auto'` | No host chrome and no host signal, so CBX follows the OS. |

**Why the two light-only hosts pin rather than report `auto`:** reporting `auto` would let
`prefers-color-scheme` darken *CBX alone*, leaving a dark CBX panel sitting inside permanently light
host chrome. Pinning light keeps the two in step. On those hosts
[`KenedoView`](com_configbox_kenedo_view.md#51-the-wrapper-carries-the-manifest--getviewattributes)
stamps `data-bs-theme="light"` on the admin view wrapper, which also suppresses the OS fallback in
`admin-theme.css`.

> If WordPress or Magento ever ships an admin dark mode, that platform's `getAdminColorScheme()` is the
> one place to read its signal.

## 3. The tokens

Tokens are defined on **four roots**, not one: `.cb-content` (every CBX view wrapper, and where the
namespaced Bootstrap is scoped), `body.admin.com_configbox` and `.configbox-admin-index` (host page
wrappers that `admin.css` paints with `--cb-body-bg`, and which sit *above* `.cb-content`), and
`.kenedo-popup`.

**`.kenedo-popup` is a token root of its own for a reason.** `KenedoPopup.open()` clones the popup out
of the view wrapper and appends it to `<body>`, so it cannot inherit tokens from `.cb-content` — and on
a host where the body itself carries tokens, it would otherwise pick up the body's scheme instead of the
one its origin resolved to. `kenedo.js` stamps the origin's effective `data-bs-theme` onto the clone;
unstamped means auto, and the media block takes over.

The set, by group:

| Group | Tokens |
|---|---|
| **Surfaces** | `--cb-body-bg` (tracks Joomla Atum's grey via `--template-bg-light`), `--cb-surface`, `--cb-surface-2`, `--cb-surface-3`, `--cb-overlay` |
| **Text** | `--cb-text`, `--cb-text-strong`, `--cb-text-muted`, `--cb-text-faint`, `--cb-text-inverse` |
| **Borders** | `--cb-border`, `--cb-border-strong`, `--cb-border-subtle` |
| **Brand & links** | `--cb-brand`, `--cb-brand-contrast`, `--cb-link`, `--cb-link-hover`, `--cb-link-text` (a small link in running text - the dashboard cards' "All …" links, the news; a host whose link blue is under 4.5:1 re-points it, as the Magento skin does), `--cb-accent` |
| **Semantic** | `--cb-success`, `--cb-warning`, `--cb-danger`, `--cb-info`, `--cb-required`, each with a `-bg` twin |
| **Warning (amber)** | `--cb-warning` (accent, icons, rules - 4.6:1 on white), `--cb-warning-text` (text on the soft fill, 7:1 light / 7.9:1 dark), `--cb-warning-bg` (light `#fdf6e8`; dark the amber at 10 % alpha over the surface), `--cb-warning-border`. The same token roots set Bootstrap's `--bs-warning-text-emphasis`, `--bs-warning-bg-subtle`, `--bs-warning-border-subtle` and the solid `--bs-warning` / `--bs-warning-rgb` (`#eea83f`, dark text on it 7.6:1) from them, so `.alert-warning`, `.text-bg-warning` badges and the `*-subtle` utilities inside `.cb-content` are the amber, not Bootstrap's lemon (since 2026-12-14) |
| **Form fields** | `--cb-input-bg`, `--cb-input-text`, `--cb-input-border`, `--cb-input-focus-border` |
| **Buttons** | `--cb-primary` (+ `-border`, `-hover`, `-hover-border`), `--cb-btn-bg`, `--cb-btn-text`, `--cb-btn-border`, `--cb-btn-hover-bg`, `--cb-btn-hover-border` |
| **Customer form** | `--cb-customerform-required-mark` — the star of a required field, consumed by `customerform.css`, which the **storefront** loads too. On the storefront `admin-theme.css` is absent and the rule falls back to the storefront's own `--cb-text-muted` (`assets/css/storefront.css`, light and dark). |
| **Elevation** | `--cb-shadow-sm`, `--cb-shadow`, `--cb-inset-shadow` |
| **Charts** | `--cb-chart-1`, `--cb-chart-2`, `--cb-chart-3`, `--cb-chart-muted` - the dashboard's Commerce panel ([`com_configbox_commerce_dashboard.md`](com_configbox_commerce_dashboard.md#charts) has the values and why) |
| **Editor palette** | node/token fills for the calc, rule and matrix editors, tuned to stay legible on both schemes. `--cb-node-selected` is the canvas's selection *outline* (near-white in dark); `--cb-node-picked` is the *fill* of the picked subject in the subject picker — keep the two apart, a near-white fill is a white chip in a dark list |

The operator and bracket fills are `--cb-node-orange` (operators, combinators, quotations; with
`--cb-node-orange-soft`) and `--cb-node-yellow` (brackets and functions; an amber, with `-soft` and
`-edge`). The dashboard's tiles use `--cb-node-orange` too, so a custom value changes both.

Two tokens belong to a **skin**, not to `admin-theme.css`: `--cb-field-box` (the tint of the box
every form field sits on) and `--cb-field-gap` (the one gap between two fields). They are set on
`.cb-content .cb-form` by a native skin - see `com_configbox_host_stylesheets.md` §3a - and do not
exist in the classic look.

One token is not a colour and catches people out: **`--cb-select-caret`** is Tom Select's
single-select caret as a `background-image` SVG with the stroke colour baked into the data URI — it
cannot reference a variable, so it is swapped wholesale per scheme. Its stroke mirrors
`--cb-text-muted`; change one and change the other.

One token is a length, set by a **host skin**: **`--cb-host-top`** — the height of a bar the host keeps
fixed over the top of the window. Everything CBX fixes to the full height of the window starts below it
(`top: var(--cb-host-top, 0px)`): the per-screen help drawer (`.cb-help-drawer-body`), the AI assistant
panel (`.cb-assistant-window`) and the help's image lightbox (`.cb-help-lightbox`). Without it the bar
covers the drawer's header and close button, and the drawer cannot be closed. Per host:

| Host | `--cb-host-top` | Why |
|---|---|---|
| WordPress (wp-admin and storefront) | `var(--wp-admin--admin-bar--height, 32px)` on `body.admin-bar` (`hosts/wordpress-admin.css`, `hosts/wordpress-site.css`) | `#wpadminbar` is `position: fixed`, z-index 99999 — far above the drawer's 1030. WordPress's `admin-bar.css` defines the variable on `<html>`: 32px, 46px up to 782px wide. Up to 600px the toolbar scrolls away with the page, so a gap stays above the drawer there |
| Joomla (Atum) | unset (0) | Atum's `.header` is `position: static` and scrolls away; the sticky `.subhead` toolbar (z-index 1000) lies under the drawer |
| Magento | unset (0) | the sticky page actions and grid headers (`.page-actions._fixed`, `.sticky-header`, z-index ≤ 501) and the fixed menu (699) all lie under the drawer |

A store whose admin has a fixed bar of its own sets the token in `custom.css`, on `body` (on WordPress
`body.admin-bar`, to outrank the skin) — for example
`body { --cb-host-top: 48px; }`. The storefront builder places the assistant panel itself, below its own
bar (`builder.css`).

## 4. Vendor chrome

Two vendored widgets do not read CSS variables and need explicit per-scheme rules, which
`admin-theme.css` carries for both the explicit-dark and the auto-dark cases: **Tom Select** (the
enhanced dropdowns — control, dropdown, options, multi-select items, the remove button, and the search
field at the top of a long dropdown, including its placeholder, which is otherwise the browser's
`#757575` in both schemes) and **jQuery UI**, for the widgets of a store's own scripts - the
component's screens no longer use it, and its stylesheet comes with the script module `cbj.ui` only.

Also here: the CBX heading logo is dark artwork, so it gets a legibility treatment on dark surfaces.

**TinyMCE** is themed by skin, not by CSS: `configbox/htmleditor` picks `oxide-dark` in dark and `oxide`
in light when it initialises an editor (nearest `data-bs-theme` stamp, else the OS preference where
`admin-theme.css` is on the page). The **editing area stays white in both schemes**, deliberately — its
content is shown on the light storefront, in PDFs and in e-mails, and a dark editing area would let an
operator pick text colours that vanish there. Under `oxide-dark` the light skin's in-content CSS is
loaded after the dark one, because the dark one is made for a dark area (it blends a selected table
cell with `lighten`, which washes the text out on white). A running editor cannot change skin, so on
`cbx:color-scheme-change` each ConfigBox editor whose skin no longer matches is removed — which writes
its content back to the textarea — and initialised again; pending image uploads finish first. The undo
history does not survive the switch.

## 5. Rules for custom admin CSS

1. **Reference the tokens, never hardcode.** A hex value in custom admin CSS is a light-mode bug
   waiting for someone to switch to dark. Use `--cb-*` (and `--bs-*` where Bootstrap owns the
   component).
2. **Do not restyle in a `[data-bs-theme]` or media block.** Define your component once against the
   tokens; the tokens already flip. A colour whose only definition sits inside a dark block will not
   apply in the unstamped auto state.
3. **Edit values here, not in the consuming file.** `admin-theme.css` is the single source of colour;
   `admin.css`, `general.css`, the calc/rule/matrix editors and the per-property CSS all consume it.
4. **Check both schemes before calling it done.** Everything in the admin can be viewed light and dark;
   an interactive state that was only ever seen in one is only half-checked.
5. **Links have no underline.** Colour tells them from the text; pointing at one, or reaching it by keyboard, underlines it.
   In an alert, where a link has the colour of the text, it is bold instead. `admin.css` does this for every
   `.cb-content a`: do not add `text-decoration` of your own. The storefront follows its own design.
6. `.min.css` twins are build artifacts — regenerated by the packager, not edited.
7. **Anything that opens and closes shows it before the click.** Use the shared disclosure toggle
   rather than a bare click handler or a restyled `<details>`:

   ```html
   <button type="button" class="cb-disclosure" aria-expanded="false" aria-controls="my-panel">
     Title …
     <span class="cb-disclosure-hint">
       <span class="cb-disclosure-hint-show">Show settings</span>
       <span class="cb-disclosure-hint-hide">Hide settings</span>
     </span>
   </button>
   <div id="my-panel" hidden>…</div>
   ```

   `general.css` draws the chevron at the start (right closed, down open), pointer, hover and focus
   ring, back office and storefront alike; `assets/javascript/disclosure.js` flips `aria-expanded` and
   the panel's `hidden` (bound once by `admin.js`; a storefront view adds
   `configbox/disclosure::initOnce` to its JS init calls) and fires `cbx:disclosure`. A `<summary
   class="btn">` that opens a form gets a caret after its label automatically, and
   `.cb-disclosure-inline` puts the same caret on a link-style `<button aria-expanded>` ("More").
   A heading that already draws its own chevron (settings groups, main-menu groups, dashboard items)
   wraps its text in `<button type="button" class="cb-heading-toggle" aria-expanded aria-controls>`:
   the heading stays the click area, the button gives keyboard access and the state; its handler keeps
   `aria-expanded` in step. Any CSS that sets `display` on a `<summary>` drops the browser's triangle -
   put a chevron back.
   Pinned by `tests/specs/backend/disclosure-affordance.spec.ts` (UI-DISC-01..09).

- [Adding your own admin CSS and JS](../customization/com_configbox_assets_and_amd.md)
- [Overriding views and templates](../customization/com_configbox_overriding_views_and_templates.md)
- [Adding a custom property type](../customization/com_configbox_custom_properties.md) — including its
  per-property stylesheet

## 6. The storefront's colour scheme

The configurator storefront (`assets/css/storefront.css`, loaded by the configurator page) has a token
set of its own — one `light-dark()` declaration per colour — and decides its scheme by a simpler rule
than the back office, because a shop's theme, not CBX, owns the page around it:

| Situation | Scheme |
|---|---|
| `data-bs-theme="dark"` on `<html>` or any ancestor of the view | dark |
| `data-bs-theme="light"` on `<html>` or any ancestor | light |
| No attribute at all | **light** — the visitor's system setting is *not* followed |
| No attribute, and the class `cb-scheme-auto` on the view or an ancestor | the visitor's system setting (`prefers-color-scheme`) |
| The class `cb-scheme-light` or `cb-scheme-dark` on the view or an ancestor | light / dark, **whatever the host sets** |

**The store chooses** in **Settings → Storefront pages → Colour scheme of the storefront**
(`storefront_color_scheme`):

| Choice | Stored | Class on every storefront view |
|---|---|---|
| Same as the website (default) | `host` | none |
| Light | `light` | `cb-scheme-light` |
| Dark | `dark` | `cb-scheme-dark` |
| Same as the visitor's device | `device` | `cb-scheme-auto` |

One place decides: `KenedoView::getViewCssClasses()` asks `ConfigboxStorefrontSchemeHelper`
(`helpers/storefrontscheme.php`) for every view whose `getStyleSheetUrls()` contains
`css/storefront.css`, so a new view on the storefront design gets the class by loading that stylesheet.
The class is in the server's HTML: there is no flash of the other scheme. A dialog at the end of
`<body>` is outside the view: `configbox/dialogHost::add(dialog)` puts it there, in a `.cb-content` of its own
(Bootstrap and the storefront's styles apply inside one only) with the view's scheme. Pages that do not load `storefront.css`
(sign-in, customer and partner area, the advisor panel) are not affected.

An explicit `data-bs-theme` wins over "no attribute" and over `cb-scheme-auto`. **Light is the default since
2026-12-16** (before, a page without the attribute followed the system): Magento's Luma and most
WordPress themes are light-only and declare nothing, and a visitor with a dark system got a black
configurator inside a white shop. A host that has a dark mode of its own says so the standard way — the
Joomla demo site's colour-scheme switch stamps `data-bs-theme` on `<html>` before the first paint — and
a shop that wants the system setting followed without a switch chooses *Same as the visitor's device*. There is no dark rule to write: the tokens resolve per scheme by
themselves, and a store's own values for `--cb-primary`, `--cb-surface` … on `.cb-content` win over
them (they are declared at zero specificity). A store that restates tokens gives them a value for
each scheme it allows - with `light-dark()`, or per `data-bs-theme` as the Joomla demo site's
`user.css` does; a light-only value next to `cb-scheme-auto` leaves white cards on a dark ground. A
stylesheet that restates tokens per `data-bs-theme` has to restate them for `.cb-scheme-light` and
`.cb-scheme-dark` as well (the demo site's `user.css`, sections 2, 2b and 17), or the store's Light and
Dark get the host's values.

## 7. See also

- [`com_configbox_host_stylesheets.md`](com_configbox_host_stylesheets.md) — the per-host anti-bleed
  stylesheets, which consume these tokens
- [`com_configbox_kenedo_view.md`](com_configbox_kenedo_view.md#51-the-wrapper-carries-the-manifest--getviewattributes)
  — the view wrapper that stamps `data-bs-theme` where the host does not
- `assets/css/admin-theme.css` — the token layer itself, documented inline
