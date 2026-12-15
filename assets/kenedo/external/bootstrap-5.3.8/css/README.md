# Vendored Bootstrap 5.3.8 — the two ConfigBox amendments

This is stock Bootstrap with **two** deliberate changes. Both must be reapplied after every
Bootstrap upgrade, or ConfigBox's admin and storefront panels break in ways that are easy to
misdiagnose. Nothing else here is modified.

## 1. Namespaced under `.cb-content`

`scss/bootstrap-namespaced.scss` is a hand-written entry point that wraps most of Bootstrap's
imports in a `.cb-content` block, so the bundle cannot restyle the host (Joomla, WordPress or
Magento) around us.

`_root`, `_modal`, `_tooltip` and `_popover` are imported **outside** that block on purpose:
overlays get appended to `<body>`, so a `.cb-content`-scoped rule would never reach them. Keep it
that way — and remember it when writing selectors or scoping custom properties.

## 2. rem lengths anchored on `--cbx-rem`

Every rem length in the compiled CSS is a multiple of a ConfigBox custom property:

```css
padding: 0.375rem   →   padding: calc(0.375 * var(--cbx-rem, 1rem))
```

**Why.** `rem` always resolves against `:root`, no matter how deeply a rule is namespaced — so
amendment 1 cannot help here. The Magento 2 backend sets `html { font-size: 62.5% }` (1rem = 10px)
because its own admin UI is built on that base. Bootstrap assumes the 16px default, so inside the
Magento admin every Bootstrap length rendered at 62.5%: `.form-control` measured 10px font /
3.75px padding / 3.75px radius instead of 16px / 6px / 6px. Tiny buttons, cramped inputs.

**How it is switched on.** Hosts that need a correction declare it once — currently only Magento 2,
in `assets/css/hosts/magento2-admin.css`:

```css
:root { --cbx-rem: 16px; }   /* what the bundle's rem unit is worth, whatever the host's root is */
```

Stated as an absolute length on purpose. A relative `1.6rem` is only correct while the host keeps a
62.5% root: on a **Hyvä** storefront (Tailwind's preflight sets no `font-size`, so the root stays
16px) it computes to 25.6px and blows ConfigBox up by 60%. The cost is that ConfigBox no longer
tracks the reader's browser font-size setting — it holds its designed scale while the host's own
chrome still scales.

Where `--cbx-rem` is undefined the `1rem` fallback applies and the bundle computes **exactly** what
stock Bootstrap does — verified — so this is a no-op on Joomla and WordPress, which share this
bundle.

This is an established pattern, not a local invention: `postcss-relative-rem` exists for precisely
this problem (its own README example uses `--rem-relative-base: 1.6rem`), and Mantine ships
`calc(1rem * var(--mantine-scale))` across its design system.

**Why it is a post-compile step and not Sass variables.** All 92 literal rems live in
`scss/_variables.scss`, which makes a variables-only edit look tempting. It does not work:
Bootstrap does arithmetic on those values (`$spacer * .25`, `$font-size-base * .875`) and Sass
cannot multiply a `calc()`. That is why the real-world implementations above are post-compile too.

## Upgrade procedure

1. Download the new Bootstrap package and replace `scss/` (keep `bootstrap-namespaced.scss`).
2. Re-apply amendment 1 if the upstream import list changed — diff `bootstrap.scss` against
   `bootstrap-namespaced.scss` and keep the four overlay partials outside the `.cb-content` block.
3. Recompile `bootstrap-namespaced.scss` (PhpStorm's file watcher, or any Sass CLI) to
   `bootstrap-namespaced.css` + `.min.css`.
4. Re-apply amendment 2 — **this is the step that is easy to forget**:

   ```
   build/scope-bootstrap-rem.sh            # rewrite
   build/scope-bootstrap-rem.sh --check    # gate: fails if any unscoped rem remains
   ```

   It is idempotent, so re-running is safe. It reads the active Bootstrap version from
   `KenedoView::getStyleSheetUrls()`, so bump that path and the script follows.
5. Sanity-check a ConfigBox admin page inside the Magento backend — that is the host that exposes
   the regression. Buttons and inputs at normal size means both amendments took.

## Tom Select rides along

`assets/kenedo/external/tom-select-2.6.2/css/tom-select.bootstrap5{,.min}.css` is re-anchored by
the same script and is part of its default set. Its Bootstrap 5 theme sizes itself in rem to match
Bootstrap's controls, so leaving it behind put 62.5% padding on select controls sitting right next
to correctly sized `.form-control`s — visibly worse than the original bug. Re-run the script after
upgrading Tom Select too; `--check` gates both.

## The convention for ConfigBox's own CSS

**A Bootstrap-scale length written in ConfigBox's own stylesheets goes through `--cbx-rem` too**, or
it silently sits at the host's scale while everything around it moved:

```css
padding: 0.5rem;                              /* wrong - resolves against the host root  */
padding: calc(0.5 * var(--cbx-rem, 1rem));    /* right                                   */
```

This already bit `assets/css/admin.css` (the `--bs-btn-*` overrides on task buttons are Bootstrap's
`.btn-sm` tokens verbatim), `customerform.css` (Bootstrap's floating-label height formula),
`general.css` and `commerce2-checkout.css` — all converted. It applies to **negative** lengths too:
the negative margins that counteract control padding must move with it.

These are hand-authored sources, so they are deliberately **not** in the script's `--check` set —
that gate belongs on the vendored bundles, which get regenerated. Passing one of these files to the
script explicitly is fine; `assets/css/hosts/*` is refused outright, since those files *declare*
`--cbx-rem` and rewriting the declaration would make it self-referential.

## Notes

- The compiled files exist **twice** — here in `css/` and again in `scss/` (byte-identical, an
  artifact of how the watcher is configured). Both are committed and the script rewrites both;
  do not let them drift.
- `bootstrap-namespaced.min.css` is **committed** here, unlike ConfigBox's own `.min.css` files
  which are gitignored build artifacts — `build/minify-css.sh` excludes `external/`, so this one
  comes from the vendored package and must be kept in sync by hand.
- `bootstrap-namespaced.css.map` is not regenerated by the rem rewrite. Line numbers stay valid;
  column offsets within a line are shifted.
- `assets/kenedo/external/bootstrap-4.6.0/` is an older vendored copy that nothing references.
  It is deliberately left unamended.
