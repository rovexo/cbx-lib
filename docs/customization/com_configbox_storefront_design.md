---
description: "The storefront's design rules for anyone who designs or restyles a CBX store, people and AI design tools alike: what to ask first, how the copy reads, the colour, type, space and shape tokens, states, light and dark, icons, the component classes, and how a store re-brands in one CSS rule."
---

# Storefront design guide

The CBX storefront is the product list, product page, configurator, cart, checkout, quotes, orders and
the customer and sales partner areas a shopper sees. It is **white-label**: it sits inside a store's
own website (Joomla, WordPress, Magento, or an application on Laravel or Symfony), and a store makes it its own mostly by changing one accent
colour. Design within the host page, never over it.

This page holds the design rules: the questions to ask before designing a screen, how the copy reads,
the tokens, states, icons and component classes. It is written for the people and the AI design tools
(Claude Design and similar) that design a screen, restyle a store or check a design. Start at
[Designing a custom storefront](storefront/README.md), which leads to every screen. These pages
go with it:

- [Storefront screens and their variants](../functional/com_configbox_storefront_screens.md) lists
  every screen, what it is for, and which buttons and exits each variant has.
- [Assets & JavaScript](com_configbox_assets_and_amd.md) and
  [Views & templates](com_configbox_overriding_views_and_templates.md) say where a store's CSS and
  templates go.

The values below are the ones in `assets/css/storefront.css`, which declares the tokens and the base
components. Page layouts live in their own files (`configurator.css`, `cart.css`, `checkout.css`,
`commerce2-checkout.css`). When this page and the stylesheet disagree, the stylesheet is right.

---

## 1. Questions to ask before designing a screen

The same screen looks different from store to store and from visitor to visitor. Ask these first,
then design the variant they name. If nobody answers, use the defaults in brackets, design every
variant the screen has, and label each one with the short names from
[Storefront screens and their variants](../functional/com_configbox_storefront_screens.md).

1. Is Commerce **off**, in **evaluation** or **live**? *(off)*
2. Are **sales partners** turned on? Are **direct customers** turned on? *(neither)*
3. Are new quotes priced **automatically** or **manually**? *(automatically)*
4. Who is the visitor: a **guest**, a signed-in **customer**, a **sales partner**, or a partner's
   **approver**? *(guest)*
5. For that visitor, are prices **shown**, **on request** ("Prices on request") or **hidden** (no
   prices, no note)? *(shown)*
   And what may the visitor's customer group do: check out, request quotes, or both? A guest counts as the
   default customer group. *(both)*
6. **Net or gross**: B2B or B2C customers, and does the store show gross prices to B2B customers too?
   *(gross, B2C)*
7. For the configurator, which **page layout**: picture and overview left, questions left, picture
   across the top, one column, or no picture? *(picture and overview left)*
8. Which **platform**: Joomla, WordPress, Magento, Laravel or Symfony? On Magento, Magento owns the checkout; on
   Laravel and Symfony the page around the storefront is the application's own layout. *(Joomla)*
9. Which **colour scheme** does the store set: *Same as the website*, *Light*, *Dark* or *Same as the
   visitor's device*? *(same as the website, which is light where the website sets nothing)*

Then ask the questions of the screen itself: every [screen page](storefront/README.md#the-screens) starts
with its own short list, with defaults. Ask which **languages** the store uses too
([how long each one gets](storefront/texts/README.md#the-languages)).

Never draw a button a variant does not have. For example, a sales partner whose prices are manual or
whose company may not place orders gets "Add to a quote" and no "Add to cart", and while prices are on
request the cart has no "Checkout". With Commerce on, a visitor whose prices are on request gets
"Add to a quote" and no "Add to cart"; "Buy as shown" stays while their group may request quotes. A guest
counts as the default customer group: its **Enable checkout** and **Enable Quotation Request** decide which
buttons a guest sees. Which buttons a visitor gets:
[the finish buttons](../functional/com_configbox_storefront_screens.md#2-the-finish-buttons) and
[the ways out of the cart](../functional/com_configbox_storefront_screens.md#3-the-ways-out-of-the-cart).

## 2. Content

- **Plain, short, sentence case.** Button labels say what happens: "Add to cart", "Add to a quote",
  "Request a quote", "Save cart for later", "View selections". No Title Case and no
  exclamation marks.
- **Address the shopper as "you"; the store speaks as "we"** in notes and e-mails: "Prices on
  request – you receive them with your quote."
- **Typography in copy:** an en dash with spaces for asides ( – ), a real ellipsis for something in
  progress ("Placing your order…"), and a middle dot between short facts in one line
  ("net · € 1,249.00 incl. tax · Ships in 2 weeks").
- **States say what is happening.** A busy button shows its busy label ("Adding to cart…") in place
  of its idle one. Figures being recalculated stay in place, dimmed.
- **The store formats every price** (currency, decimals, "net" or "incl. tax" beside the figure).
  Never hard-code a currency symbol in a design meant for every store.
- **No emoji, no marketing superlatives.** The store's own product copy is the only voice that may be
  warmer.
- **Use the real wording.** [Default texts](storefront/texts/README.md) has the shipped texts of every screen
  in English, with its longest translation.
- **Every string is translated.** Leave about 30 % room for longer words; one label in ten needs 60 to 80 %
  in French, Spanish, Hungarian or German, so let buttons wrap. German compounds move
  to the next line whole and are hyphenated only where they are wider than the whole row. Texts are changed with [language overrides](com_configbox_language_overrides.md),
  not in templates.

## 3. Colour

Eleven colour tokens. Each has a light and a dark value in one `light-dark()` declaration, except `--cb-rating`, which is `--cb-primary` unless a store sets it:

| Token | Light | Dark | Use |
|---|---|---|---|
| `--cb-ground` | `#F3F4EF` | `#0F1317` | The page behind the storefront's panels. |
| `--cb-surface` | `#FFFFFF` | `#181D24` | The paper on it: cards, tiles, fields, steps, dialogs. |
| `--cb-text` | `#12161C` | `#E8EBF0` | The ink. |
| `--cb-text-muted` | `#454C57` | `#A3ABB7` | Secondary copy, hints, the hover border. |
| `--cb-border` | `#D5D8CF` | `#323A46` | Quiet 2px lines: cards, tiles, dividers. |
| `--cb-field-border` | `#A9B2B0` | `#56636D` | The 1px line of what one types or picks in: fields, searchable selects, steppers. |
| `--cb-field-focus-border` | `--cb-primary` | `--cb-primary` | The line of a field with the focus. |
| `--cb-primary` | `#0E5A5E` | `#6FC7CB` | The single accent. |
| `--cb-text-inverse` | `#FFFFFF` | `#0F1317` | Text on the accent. |
| `--cb-danger` | `#B3261E` | `#FF8A80` | Errors only. |
| `--cb-rating` | `--cb-primary` | `--cb-primary` | Rating stars and their bars. |
| `--cb-tile-disabled-surface` | `#ECEDE7` | `#13171C` | A tile whose answer cannot be chosen: a step off the paper. |

- Text and muted text read at 7:1 or better on ground and surface in both schemes.
- The accent fills primary buttons, chosen chips and the current step, and outlines a chosen tile or
  option. In dark, the accent is a lighter teal with dark text on it.
- **The accent is also text and outline**, so it has to stand out from the page, not only carry text:

  | The accent as | For example | Against | At least |
  |---|---|---|---|
  | Text | A hovered link, the current step's number, a Buy link in a description | `--cb-ground` and `--cb-surface` | 4.5:1 |
  | Outline or mark | A chosen tile's border and check mark, the current thumbnail's frame, the spinner | `--cb-ground` and `--cb-surface` | 3:1 |
  | Fill, with text on it | The primary button, a chosen chip | `--cb-text-inverse` | 4.5:1 |

  It is one colour for all three, so in practice it needs 4.5:1 everywhere, in both schemes. The
  shipped accent has 7:1 or more. How to find one for a brand: [Re-branding](#choosing-the-accent).
- There is no success green and no warning yellow. A status is a badge with words in it.
- A field's border is calm: about 2:1 against the field and the ground. Its label and the white (dark: lighter) paper
  show where it is too. A store that has to meet WCAG 1.4.11 (3:1) sets `--cb-field-border: light-dark(#868B83, #6B7686)`.
- The border of cards and tiles is quiet (about 1.4:1). State never rests on it alone: hover darkens it to
  `--cb-text-muted`, focus to `--cb-text`, and choosing turns it `--cb-primary`.

## 4. Type

Two families, both variable fonts that ship with CBX, so no font CDN is needed:

| Family | Token | Use |
|---|---|---|
| Space Grotesk, 600 | `--cb-font-display` | Titles, prices and amounts. |
| Inter | `--cb-font-text` | Everything else. |

| Size token | rem | Use |
|---|---|---|
| `--cb-title-xl` | 2.5 | Page titles and the big price. |
| `--cb-title-lg` | 1.625 | Headings and amounts, largest to smallest, in the display family. |
| `--cb-title-md` | 1.375 | |
| `--cb-title-sm` | 1.1875 | |
| `--cb-text-base` | 1 | Buttons (600). |
| `--cb-text-md` | 0.9375 | Body and fields (400); labels and tile titles (500). |
| `--cb-text-sm` | 0.875 | Hints, in muted. |
| `--cb-text-xs` | 0.8125 | The eyebrow: uppercase, +0.06em. |
| `--cb-field-font-size` | `--cb-text-md` | The text in a field (input, select, textarea, searchable list). Change this one. |
| `--cb-field-text` | | What a field draws: `--cb-field-font-size`, but on a touch screen (`pointer: coarse`) at least 16px. Read it, don't set it. |

**Fields on phones.** iPhone Safari zooms the page into a field whose text is under 16px when it gets the
focus, and does not zoom out again - a dialog is then wider than the screen. So on a touch screen every
field of the component's pages writes at `max(16px, var(--cb-field-font-size))`. A store that sets its own
size keeps it when it is 16px or more; a smaller one is lifted on touch screens only. A rule of the store's
own that sizes a field should use `var(--cb-field-text)`, not a fixed size. The viewport tag is left alone
(no `maximum-scale`): people may still zoom.

Prices use tabular figures, so they keep their width while their value changes.

A store may use its own typefaces instead: see [The brand's typeface](#the-brands-typeface).

## 5. Space, size and shape

**Space.** Use the gap scale; never fixed pixels for spacing.

| Token | rem |
|---|---|
| `--cb-gap-2xs` | 0.25 |
| `--cb-gap-xs` | 0.5 |
| `--cb-gap-sm` | 0.625 |
| `--cb-gap-md` | 0.875 |
| `--cb-gap-lg` | 1 |
| `--cb-gap-xl` | 1.5 |
| `--cb-gap-2xl` | 2 |
| `--cb-gap-3xl` | 3.5 |

Every type size and gap is a multiple of `--cbx-rem` (default `1rem`), so a store whose root font
size is not 16px can scale the whole storefront with one variable.

**Size.** Controls are tall:

- `--cb-control-height` 52px: fields, tiles and large buttons.
- `--cb-button-height` 48px: buttons.
- `--cb-target` 44px: the minimum hit area of anything you can press.
- `--cb-icon` 20px.

**Shape.** Rounded, not round:

- `--cb-radius-control` 14px: buttons, fields, tiles, options, steps and notices.
- `--cb-radius-panel` 20px: cards and dialogs.
- `--cb-radius-popover` 12px: popovers.
- `--cb-radius-inner` 8px: pictures inside a tile.
- `--cb-radius-pill`: chips and badges.

**Borders, not shadows.** Every component sets `box-shadow: none`. Separation comes from ground
against surface and from 2px lines (`--cb-line-width`). An alert dialog is a 2px `--cb-danger` ring
inside the card.

## 6. States and motion

| State | How it shows | Markup |
|---|---|---|
| Hover | A border goes to `--cb-text-muted`; a ghost or outline button gets a light tint of the ink. | |
| Focus on a button or link | `--cb-focus-ring`: 3px solid `--cb-text`, 2px off the control - the tokens `--cb-focus-color`, `--cb-focus-width`, `--cb-focus-offset`. The same ring on everything one can press or tick ([Accessibility](com_configbox_accessibility.md)). | |
| Focus in a field | The border in `--cb-field-focus-border` and a soft ring, `--cb-field-focus` (a `box-shadow`: 3px of the accent at 16 %). With an error, the border stays red and the ring is `--cb-field-focus-invalid`. The same for text, number, date and search fields, textareas, selects, searchable selects, phone numbers and the sign-in. | |
| Chosen | A `--cb-primary` border and a filled check mark. The check is always in the tile, hidden until chosen, so choosing never moves anything. | the tile's input is checked |
| Described | An (i) of `--cb-info-size` (24px, a 44px tap on touch screens): in a text tile beside the name's first line, left of the check mark; over a picture's top-right corner, level with the check. `--cb-info-inset` moves it. | the answer has a description shown as a popover or dialog |
| Not available | A tile gets a dashed border and `--cb-tile-disabled-surface`; its name, price and box fade to `--cb-tile-disabled-opacity` (50 %), its picture to 35 % in grey (`--cb-tile-disabled-picture-opacity`, `--cb-tile-disabled-picture-filter`). Its line why stays fully readable. A button fades to 45 %. | `disabled` on the input or button, or `aria-disabled="true"` on a button |
| Busy | The spinner sits in the button's padding, the busy label replaces the idle one, and the button keeps its size. | `is-busy` on the button; the busy text in `data-label` of `cb-btn-label-busy` |
| Error | The field's border in `--cb-danger`, the message under it in `cb-error-text`, after a warning sign (`--cb-error-icon`), never colour alone. The message's line is there while it is empty, so nothing moves. After a failed submit of the checkout or a quote request, the first field with a problem takes the focus and is scrolled into view ([Accessibility](com_configbox_accessibility.md#when-a-form-has-something-wrong)). | `aria-invalid="true"` on the field, or `has-error` on its wrapper |

Motion is almost none: a 0.8s spinner, a skeleton shimmer and a 0.15s fade on recalculated figures.
With reduced motion the spinner slows to 2.4s. Nothing slides or bounces.

## 7. Light and dark

The storefront is light unless something says otherwise. The store setting **Colour scheme of the
storefront** ([Configuration §1.4a](../functional/com_configbox_configuration.md)) decides:

| Setting | Class on the view | Result |
|---|---|---|
| Same as the website (default) | none | The website's `data-bs-theme`; light where it sets none. |
| Light | `cb-scheme-light` | Light, whatever the website sets. |
| Dark | `cb-scheme-dark` | Dark, whatever the website sets. |
| Same as the visitor's device | `cb-scheme-auto` | The visitor's system setting, unless the website sets `data-bs-theme`. |

The server prints the class, so the page is painted in the right scheme from the first moment.
Design both schemes.

## 8. Layout

- The configurator sits in a `--cb-radius-panel` frame on `--cb-ground`, with a price bar fixed to
  the foot of the window. On a phone the bar reads "net · View selections".
- The steps become "Step 1 of 4" and a segmented bar on a phone.
- Tiles flow one to four per row, depending on the width.
- Lists and forms stay one column on a phone.
- The page layouts per screen, and which settings change them, are in
  [Storefront screens and their variants](../functional/com_configbox_storefront_screens.md).

### The website around the storefront

The storefront is the content of a page of the store's website. In a mockup, draw the website around it
lightly and leave its design alone:

- **Header and footer** are the website's: logo, menu, language and cart links. Take them from the real
  website. If there is none to look at, draw a plain bar with a logo and a menu, and a plain footer,
  and say that they are stand-ins.
- **Width.** The main screens fill the website's content column. Use the real website's. If it is
  unknown, take 1320px on a 1440px screen. The customer and sales partner areas are at most 1320px wide, and the
  quote request and Save cart 64rem.
- **A pinned header** takes part in the layout: columns that stay in view stop 1rem below it. Draw it
  in its pinned state when you show the page scrolled.
- **The breadcrumb** depends on the platform. On Joomla the website's own breadcrumb carries the product.
  On WordPress the product page draws one. On Magento, Magento's own pages have Magento's.
- **On Magento** the product list, the product page, the cart and the checkout are Magento's. CBX brings the
  configurator, and with Commerce its quote pages and the customer and sales partner areas.
- The website's typeface and colours stop at the storefront's edge unless the store
  [re-brands](#11-re-branding-a-store) it.

## 9. Icons

The storefront draws line icons of its own, among them `info`, `chevron-down`, `chevron-left`,
`chevron-right`, `expand`, `arrow-right`, `search`, `calendar`, `eyedropper`, `close`, `chat`,
`minus`, `plus`, `shield`, `check`, `warning` (errors), and a filled check for a chosen tile; the full list is
`ConfigboxStorefrontIconHelper::$paths`.

- They are drawn on a 20 × 20 grid as 1.8px round-capped strokes, printed as inline SVG in
  `currentColor` by `ConfigboxStorefrontIconHelper` (`helpers/storefronticon.php`).
- Icons are decorative: the control around one always carries the words, as a visible label or an
  `aria-label`.
- No icon font and no emoji. Font Awesome is for the back office only.

## 10. Components

The components have class names of their own instead of Bootstrap's, so a host template that restyles
`.btn` or `.form-control` cannot change them. Every rule is scoped `.cb-content .cb-x`, so markup only
takes the storefront's look inside a `.cb-content` element.

| Component | Classes |
|---|---|
| Button | `cb-btn` with `cb-btn-primary`, `cb-btn-outline` or `cb-btn-ghost`; `cb-btn-lg`, `cb-btn-block`; busy labels `cb-btn-label-idle` / `cb-btn-label-busy` |
| Icon button | `cb-icon-btn` |
| Link | `cb-link`, `cb-link-quiet`. A `cb-link` in the text's colour is underlined, so that it reads as a link. One that already shows it - an icon inside (`cb-icon` or an `svg` as a direct child), the accent colour (`cb-link-accent`), a `summary` - has no underline until the pointer or the focus is on it. Never both marks at rest |
| Labels inside the fields | `cb-float-fields` on what holds a form's fields: each field box (`commerce2-field`, `commerce2-quote-dialog-field`, `cb-form-field`) whose `cb-label` is followed at once by an `input.cb-field`, a `textarea.cb-field` or a `cb-phone` shows the label inside the field. Each field needs `placeholder=" "`. The dialog "Add to a quote" uses it; one field alone uses `cb-float` |
| Field | `cb-field`, `cb-select`, `cb-field-number`, `cb-field-mono`, `cb-field-unit`, `cb-field-btn`, `cb-field-row`; `cb-label`, `cb-hint`, `cb-optional`, `cb-error-text`; `cb-form-field` around label (above), field and message |
| Quantity (− field +) | `cb-stepper` around a `cb-field` |
| Tile | `cb-tile` with `cb-tile-input`, `cb-tile-box`, `cb-tile-picture`, `cb-tile-text`, `cb-tile-aside`, `cb-answers-note` (why it cannot be chosen), `cb-tile-check`; `cb-tile-stacked` |
| Chip, swatch | `cb-chips`, `cb-chip`; `cb-swatch`, `cb-swatch-preview` |
| Option row | `cb-options`, `cb-option`, `cb-option-title`, `cb-option-text`, `cb-option-hint`, `cb-option-aside` |
| Check box | `cb-check` |
| Card, notice | `cb-card`, `cb-summary-card`; `cb-notice` |
| Badge | `cb-badge`, `cb-badge-quiet`, `cb-badge-strong` |
| Steps | `cb-steps`, `cb-step`, `cb-step-number`, `cb-step-title`; `cb-progress` |
| Disclosure | `cb-disclosure` |
| Price | `cb-price` with `cb-price-main`, `cb-price-figure`, `cb-price-was`, `cb-price-note`, `cb-price-recurring`, `cb-price-text`; `cb-price-lg`, `cb-price-xl` |
| Summary table | `cb-summary-table` |
| Price bar | `cb-pricebar-inner`, `cb-pricebar-price`, `cb-pricebar-amount`, `cb-pricebar-meta`, `cb-pricebar-actions`, `cb-pricebar-busy`. The bar itself (`cb-pricebar`), its place on the page and its phone line are in `configurator.css`; the cart's in `cart.css`. |
| Facts | `cb-facts`, `cb-fact` |
| Checkout section | `cb-section`, `cb-section-head`, `cb-section-number`, `cb-section-title` |
| Dialog | Bootstrap's modal, with `cb-dialog-alert` for an alert. At the end of `<body>` it needs a `.cb-content` around it (`configbox/dialogHost`) |
| Loading | `cb-skeleton` |
| Error summary (opt-in) | `cb-error-summary` with `cb-error-summary-title`, `cb-error-summary-list` (checkout part `errorsummary`, not rendered unless your template does) |
| A form's notice | `cb-form-notice` on a `cb-notice cb-notice-danger`: a problem that belongs to no field, above the form's buttons |
| Skip link | `cb-skip-link` in a `cb-skip-link-host`, put first into the page by `configbox/a11y` |
| Text | `cb-title`, `cb-eyebrow`, `cb-icon` |

The markup for each one is in the storefront's templates under `views/<view>/tmpl/`. A template
override must keep the class names and hooks that
[Views & templates](com_configbox_overriding_views_and_templates.md) lists.

## 11. Re-branding a store

The tokens are declared on `:where(.cb-content)`, with zero specificity, so one rule of the store's
own wins. Put it in `data/customization/assets/css/custom.css`, which loads last
([Assets & JavaScript](com_configbox_assets_and_amd.md)):

```css
.cb-content {
	--cb-primary: light-dark(#7A1F3D, #F2A7BF);
	--cb-radius-control: 6px;
}
```

| Token | Change it? |
|---|---|
| `--cb-primary` | **Yes**, it is the brand. See [Choosing the accent](#choosing-the-accent). |
| `--cb-font-display`, `--cb-font-text` | **Yes**, where the brand has its own typeface. See [The brand's typeface](#the-brands-typeface). |
| `--cb-radius-control`, `--cb-radius-panel`, `--cb-radius-inner`, `--cb-radius-popover` | **Yes**, together: a square brand sets all four to 0 to 4px. |
| `--cb-ground` (with `--cb-surface`, `--cb-border`, `--cb-field-border`) | **If the website's background asks for it.** See [Changing the background](#changing-the-background). |
| `--cb-text-inverse` | Only when the new accent needs it. |
| `--cb-text`, `--cb-text-muted`, `--cb-danger` | Better not: they are chosen for reading, and error red stays error red. |
| Sizes and gaps | Better not one by one. `--cbx-rem` scales all of them. |

- Give every colour a value for both schemes, in one `light-dark()`.
- Prices use tabular figures (`font-variant-numeric: tabular-nums`). If your font draws a slashed zero with them, `font-feature-settings: 'tnum' 0` on `.cb-content .cb-price` and the other price classes in your `custom.css` turns them off.
- Change tokens rather than component rules. A store that restyles `.cb-btn` itself has to follow
  every update of the stylesheet; a store that changes `--cb-primary` does not.

### Choosing the accent

Start from the brand's main colour and measure it. The steps use OKLCH, the colour notation CSS
knows as `oklch(lightness chroma hue)`, because its lightness matches what the eye sees.

1. **Light scheme.** If the brand colour has 4.5:1 on `--cb-ground` and on `--cb-surface`, use it as it
   is.
2. **If it does not** (most oranges, yellows and light greens), keep the hue and lower the lightness until
   it does. At a lightness of 0.50 practically every hue passes. The exact brand colour keeps its place in
   the logo, the website's header and pictures, and the storefront's buttons get its darker shade. Do not
   put dark text on a light accent instead: the button would pass, but the chosen tile's border and
   accent-coloured text would not.
3. **Dark scheme.** Keep the hue, set the lightness to about 0.78 and the chroma to at most 0.12. That
   gives about 8:1 on both dark backgrounds, and the dark `--cb-text-inverse` reads on it.
4. **Measure all of it**: accent on ground, accent on surface, `--cb-text-inverse` on accent, each in both
   schemes, each at least 4.5:1.

| Brand colour | On white | Light accent | Dark accent |
|---|---|---|---|
| `#0057B8` blue | 6.9:1, passes | `#0057B8` | `#8ABAFD` |
| `#F28C00` orange | 2.5:1, too light | `#A35E07` | `#EEA563` |
| `#FFC20E` yellow | 1.6:1, too light | `#8E6A01` | `#DAB155` |
| `#7AB800` green | 2.4:1, too light | `#517B04` | `#9EC772` |

If the brand insists on its exact colour although it fails, say so in the design and show the passing
shade beside it. That is the store's decision to make, not the designer's.

### Changing the background

- **Light scheme:** use the website's background for `--cb-ground` if it is white or nearly white, and
  keep `--cb-surface` white. On a pure white website set the ground to a very light grey, or keep the
  default: tiles and cards need a difference between ground and surface, because there are no shadows.
- **Dark scheme:** do not darken the light background. Keep the default `#0F1317`, or take the website's own
  dark background if it has one. For a tint of the brand, keep the default's lightness (OKLCH 0.18
  for the ground, 0.23 for the surface) and change only the hue, with a chroma of at most 0.02. The surface stays
  lighter than the ground.
- Then check `--cb-text` and `--cb-text-muted` (7:1) and the accent (4.5:1) against both again, and
  that the border of cards and tiles (about 1.4:1) and that of fields, `--cb-field-border` (about 2:1), are still visible.

### The brand's typeface

The fonts are tokens like the colours, so a store can bring its own:

```css
.cb-content {
	--cb-font-display: 'Brand Serif', Georgia, serif;
	--cb-font-text: 'Brand Sans', system-ui, sans-serif;
}
```

- The website, or an `@font-face` in `custom.css`, has to load the font. CBX loads only its own two.
- The weights in use are 600 for the display font and 400, 500 and 600 for the text font, with 700 in a few places.
- If the brand has one typeface, use it for both. If it only has a decorative one, use it for
  `--cb-font-display` alone and keep Inter for the text.
- The font needs tabular figures for prices, and all the letters of the store's languages. Space Grotesk
  has no Cyrillic, so Russian titles already show in Inter.
- Check the longest button label again: a wider typeface needs more room.

## 12. Checking a design

Check the design, and later the store, against this list. For a built customization, follow
[Testing your customization](com_configbox_customization_overview.md#testing-your-customization) too.

- Every variant of the screen that the store's settings allow, with its own buttons and exits
  ([screens and variants](../functional/com_configbox_storefront_screens.md)).
- Light and dark.
- A phone (390px) and a wide screen (1440px).
- The longest language the store uses ([which one that is](storefront/texts/README.md#the-languages)).
- The store's accent measured as text, as an outline and as a button, in both schemes
  ([the limits](#3-colour)).
- Keyboard only: every control reachable, the focus ring visible.
- Busy, error and not-available states, not only the resting one.
