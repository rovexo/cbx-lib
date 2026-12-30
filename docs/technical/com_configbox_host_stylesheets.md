# com_configbox — Host-Adaptation Stylesheets (anti-bleed CSS)

> **Scope:** the per-platform/per-theme stylesheets under `assets/css/hosts/` — how they load, what
> belongs in them, and their naming convention · **Last reviewed:** 2026-12-11

**Who this is for:** anyone fixing a host-CSS bleed into CBX output, or adjusting host chrome
around CBX, on any of the supported platforms.

CBX renders inside a host shell it does not control — the Joomla administrator, wp-admin, the
Magento backend, a site's frontend theme. Those shells ship their own global CSS, and some of it
**bleeds** into CBX output: a host rule matches an element inside `.cb-content` and out-guns
CBX's own stylesheet, either by specificity or simply by loading later. The reverse also needs
handling: sometimes CBX must adjust the host's chrome around itself (hide a host page title,
paint the page background, fix a z-index against the host's menu).

Both concerns live in one mechanism: **host-adaptation stylesheets** under `assets/css/hosts/`,
loaded conditionally per **platform**, **area** (admin/site) and — where the host has interchangeable
themes — the **active host theme**. All paths in this doc are relative to
`docroot/components/com_configbox/`.

---

## 1. How the loading works

```
KenedoView::getStyleSheetUrls()                          src/Framework/Mvc/View.php
  └─ KenedoPlatform::p()->getHostStyleSheetUrls()        per-platform, InterfaceKenedoPlatform
       └─ KenedoPlatform::buildHostStyleSheetUrls([...]) external/kenedo/classes/KenedoPlatform.php
```

- **`getHostStyleSheetUrls()`** is an `InterfaceKenedoPlatform` method. Each platform class
  (`external/kenedo/platforms/<platform>/general.php`) decides which stylesheet *base names* apply to
  the current request and passes them to the shared resolver.
- **`KenedoPlatform::buildHostStyleSheetUrls($baseNames)`** maps each base name to
  `assets/css/hosts/<baseName>.css` and returns full URLs **only for files that exist**. That makes
  theme-specific files optional by design: a platform can always probe for
  `joomla-admin-<template>.css` and nothing happens until someone creates the file.
- **`KenedoView::getStyleSheetUrls()`** appends the host stylesheets **after** all regular CBX
  stylesheets (so the anti-bleed counters win the source-order battle against everything of ours) and
  **before** `custom.css` (so per-site customization keeps the last word). Because this sits in the
  regular view-stylesheet pipeline, the files load correctly on full page loads *and* XHR-injected
  views, get the `.min.css` twin substitution, and get cache busting — same as every other view
  stylesheet.

## 2. Naming convention

```
assets/css/hosts/<platform>-<area>[-<theme>].css
```

| File | Loaded when |
|---|---|
| `joomla-admin.css` | Joomla backend, any admin template |
| `joomla-admin-atum.css` | Joomla backend when the active admin template is Atum (the J4/J5 default). The platform probes `joomla-admin-<template>.css` with the lowercased template name, so e.g. a `joomla-admin-fancyadmin.css` would load on installs using that template — create the file and it works. |
| `joomla-admin-isis.css` | Joomla backend when the active admin template is Isis (the J3 default) |
| `wordpress-admin.css` | wp-admin (single theme — WP's admin colour schemes only re-tint accents, so no theme variant is probed) |
| `wordpress-site.css` | WordPress frontend requests rendering a CBX view (block-theme bleed fixes) |
| `magento-admin.css` | **Legacy — nothing can load it.** The base name says Magento 1, but no M1 platform exists (`external/kenedo/platforms/` holds `joomla`, `magento2`, `standalone`, `wordpress`) and the Magento 2 platform passes only `magento2-admin`/`magento2-site` (`platforms/magento2/general.php`), so no code path ever resolves this file. Kept on disk as inherited history; delete-candidate. |
| `magento2-admin.css` | Magento 2 backend (the `Magento/backend` theme is fixed) |
| `magento2-site.css` | Magento 2 storefront requests rendering a CBX view. Carries the same `--cbx-rem: 16px` declaration as the admin file. It is stated in **px, not rem**, precisely because the site theme is interchangeable and Magento themes disagree on the root font-size: Blank/Luma descendants set `html { font-size: 62.5% }` (1rem = 10px) while **Hyvä** leaves it at 16px. An absolute value is correct under either, where a relative `1.6rem` is correct only under the first and lands at 25.6px on the second. Everything else in this file must still hold for any theme. |

| `joomla-admin-atum-native.css` | **Native skin** — Joomla backend on Atum (see §3a). Probed as `joomla-admin-<template>-native`, so another admin template gets a skin by adding its own file. |
| `wordpress-admin-native.css` | **Native skin** — wp-admin (WordPress 7 admin design) |
| `magento2-admin-native.css` | **Native skin** — Magento 2 backend |

Standalone returns no host stylesheets — there is no host chrome to adapt to.

## 3a. Native skins (`*-native.css`)

The backend is meant to look like the host it runs in — the same screens and behaviour on every
platform, with Joomla's, WordPress's or Magento's look and feel. That look lives in one **native
skin** per host, loaded last among the host files (after the fixes, before `custom.css`):

| Platform | Skin | What it follows |
|---|---|---|
| Joomla (Atum) | `joomla-admin-atum-native.css` | Atum's own custom properties (`--template-*`, `--atum-btn-*`, `--btn-primary-*`, `--form-control-*`, `--options-form-*`, `--link-color` …). Atum re-defines them per colour scheme on `<html>`, so the skin follows light/dark/auto with no dark block of its own. |
| WordPress | `wordpress-admin-native.css` | wp-admin 7's values (taken from `wp-admin/css/*.css`), with `--wp-admin-theme-color` as the accent so buttons and focus rings follow the user's admin colour scheme. Light only, like wp-admin. |
| Magento 2 | `magento2-admin-native.css` | The `Magento/backend` theme's values (taken from the compiled backend `styles.css`; it has no custom properties). Lengths in px because the backend's root is 62.5%. Light only. |

Each skin works in two layers:

1. **Tokens** — it re-points the `--cb-*` tokens (see `admin-theme.css`) and the namespaced
   Bootstrap's `--bs-*` at the host's palette. Declared on the same token roots `admin-theme.css`
   uses (`.cb-content`, the host bodies, `.kenedo-popup`), so popups cloned to `<body>` follow too.
2. **Structure** — where a token cannot express the host's look: type scale and font, panel chrome,
   the main menu (styled as the host's section navigation), the task buttons (Atum's toolbar
   buttons in its success / danger / info roles with an icon per `data-task`, WordPress buttons,
   Magento actions), list tables (Atum table, `wp-list-table`, Magento data grid), label type,
   field groups (Atum options-form fieldsets, postbox-style sections, Magento collapsible blocks).

Rules for skins:

- **CSS only, no markup changes.** The specs and the JS hang on the current DOM; a skin restyles
  `.cb-toolbar`, `.cb-task-buttons`, `.cb-list-table`, `.cb-field`, `.cb-field-group` … and never
  moves them.
- **The look is not a fix.** A rule that exists because a host rule bleeds into CBX belongs in the
  plain host file (§3). The Atum skin deliberately *reverses* some of `joomla-admin-atum.css`'s table
  counters (link colour, header size) — those restore the classic CBX look against Atum, which a
  native look does not want.
- **Forms stay vertical.** The label sits above its control on every host, even where the host
  itself puts labels in a column beside the control (Atum, the WordPress form-table, Magento) - that
  column wastes the width CBX's long labels and wide editors need. A skin restyles the label, never
  the layout.
- **A heading that toggles must not move.** A collapsible group's heading looks and sits the same
  open or closed; only the chevron turns and the fields appear below it.
- **Keep wide content inside its column.** The native type scales are larger than the classic 13px.
  `.cb-list-table-scroll` is a size container in `admin.css` (a wide listing scrolls instead of
  widening the host's flex page wrapper), toolbars wrap, and `.view-admin` breaks unbroken strings.
  A listing column that a narrow list can do without declares `listHideBelow` (see
  `com_configbox_property_types.md`) rather than a skin hiding it.
- **One left edge.** Group headings, labels and controls start on one line whatever the group
  kind. A collapsing group indents its fields by its chevron's width, and a boxed group's border
  plus padding matches it. A form never mixes loose fields with groups: a loose run gets its own
  group in the model.
- **One gap between form fields.** A skin sets the space between two fields once, for every
  property type; per-type stylesheets keep their inner spacing to themselves. The Atum skin does it
  with two custom properties on `.cb-content .cb-form`: **`--cb-field-gap`** (the gap, `.75rem`)
  and **`--cb-field-box`** (the tint of the box each field sits on; a light and a dark value).
  Custom admin CSS that adds a field-like block to a form uses the same two, with a fallback for
  hosts whose skin does not set them: `margin-bottom:var(--cb-field-gap, 1rem);
  background:var(--cb-field-box, transparent)`.
- The current screen's main-menu item carries `.cb-menu-item--current` (its groups
  `.cb-menu-item--has-current`), set by `admin.js` from the URL on load and after every view swap;
  skins style it, the classic look ignores it.
- Outside the skin files, the Joomla host's dispatcher
  (`administrator/components/com_configbox/src/Host/Component/ComponentDispatcher.php`, in the Joomla project) sets the Atum header
  title, which is what lets the Atum skin drop ConfigBox's logo row.

## 3. What belongs in a host stylesheet (and what does not)

**Belongs here:**

- **Anti-bleed counters** — re-assertions of CBX's intended values against a host rule that
  wins. Example (Atum): `.table tbody a:not(.badge):not(.btn):not(.dropdown-item)` re-colours and
  underlines CBX list links at specificity (0,5,2) and loads after our CSS;
  `joomla-admin-atum.css` counters it with one extra `.cb-content` class of specificity, using the
  same `--bs-*` / `--cb-*` tokens so light and dark mode both stay correct.
- **Host-chrome adjustments** — hiding the host's page title around CBX, painting the admin
  page background (`--cb-body-bg`), z-index fixes against host menus/toolbars. Hide *decoration*
  only: a rule that removes host **navigation** (top bar, user menu, link back to the site) strands
  the admin inside CBX, and a selector broad enough to be theme-neutral will eventually match
  a theme where the element is navigation rather than decoration. Scope those to the one theme they
  were written for — that is what the `-<theme>` file is for.
- **Platform-conditional UI hiding** — settings groups a given host doesn't use (e.g. Magento 2
  supplies maintenance mode and pricing itself, so `magento2-admin.css` hides CBX's own groups;
  the model property definitions reference the file).

**Does not belong here:**

- Platform-neutral admin styling — that is `admin.css` / `admin-theme.css` territory.
- Rules CBX needs on *every* platform, even when a `platform-*` body class would make the
  selector work everywhere. If it always loads, it is not host adaptation.
- Engine/feature CSS (configurator, editors, properties) — those have their own stylesheets.

**Writing a counter-rule well:** state *which host rule* you are countering and *why it wins*
(specificity or source order) in a comment; scope under `.cb-content`; prefer `inherit` or the
`--bs-*` / `--cb-*` tokens over hardcoded values so both colour schemes keep working.

## 4. History / provenance

- Before this mechanism, host fixes sat in labelled sections inside `admin.css`
  (`/* Joomla admin CSS changes - START */` …) and shipped to every platform. Those sections moved
  verbatim into the corresponding `hosts/` files; only genuinely platform-neutral rules stayed in
  `admin.css`.
- The WordPress adapter plugin used to enqueue its own `assets/css/adapter.css` (site-area
  block-theme fixes; the "rudimentary" predecessor of this system). Its rules are folded into
  `hosts/wordpress-site.css` and the adapter no longer enqueues anything — see the note in the
  adapter's `configbox.php`. One behavioural nuance: `adapter.css` loaded on *every* front-end
  request; `wordpress-site.css` loads with CBX views (which is where its rules matter).
- The colour-scheme side of host alignment (light/dark, `data-bs-theme`) is a separate mechanism:
  `assets/css/admin-theme.css` + `getAdminColorScheme()`, documented in
  [`com_configbox_admin_theming.md`](com_configbox_admin_theming.md). Host stylesheets consume those
  tokens but do not define any.

## 5. See also

- `../customization/com_configbox_assets_and_amd.md` — the asset pipeline these files ride
  (view stylesheets, `.min.css` twins, cache busting) and how a site adds its own CSS/JS,
  including `custom.css` (which deliberately loads *after* the host stylesheets).
- `../customization/com_configbox_admin_ui_migration.md` — the admin markup/CSS class changes a
  counter-rule targets; read it before writing selectors against admin markup.
- [`com_configbox_admin_theming.md`](com_configbox_admin_theming.md) — the admin light/dark/auto token
  layer (`--cb-*`) that host stylesheets consume: how each platform resolves the scheme, the full token
  set, and the rules for custom admin CSS.
