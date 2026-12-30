# Accessibility of the storefront — customizing it

> **Audience:** developers customizing a store · **Scope:** the focus ring, the skip link, what a form does when
> something is wrong, the live announcements, dialogs · **Last reviewed:** 2026-12-26

**TL;DR** — The storefront is built for WCAG 2.1 AA (the level the European Accessibility Act points to). What
you change through the usual channels - tokens in `custom.css`, template parts, KText overrides, script modules - keeps
it that way if you follow the notes below. The store owner's side (alt texts, the brand colour, the statement) is
in the Admin Guide: [Make your store accessible](../admin-guide/settings/make-your-store-accessible.md).

## The focus ring

Everything one can press or tick shows the same ring when it has the keyboard's focus: 3px of the ink, 2px off
the control. Fields have a quieter focus of their own (`--cb-field-focus`, see the
[storefront design guide](com_configbox_storefront_design.md#6-states-and-motion)).

| Token | Default | What it is |
|---|---|---|
| `--cb-focus-color` | `--cb-text` | The ring's colour |
| `--cb-focus-width` | `3px` | Its width |
| `--cb-focus-offset` | `2px` | Its distance from the control |
| `--cb-focus-ring` | `var(--cb-focus-width) solid var(--cb-focus-color)` | The shorthand every component uses for `outline` |

Change them in `data/customization/assets/css/custom.css`, never in a component rule:

```css
.cb-content {
	--cb-focus-color: light-dark(#7A1F3D, #F2A7BF);
}
```

The ring must stand out from the ground and the surface by 3:1 in both schemes (WCAG 2.4.7 and 1.4.11). The
default ink has more than 15:1.

A safety net in `storefront.css` gives the ring to any link, button, `summary`, check box, radio, range, file input
and element with a `tabindex` inside `.cb-content` that has no focus rule of its own. It has zero specificity
(`:where()`), so your own rule for a control of your template part wins without `!important`. Do not remove a focus
outline without drawing another one.

## The skip link

`configbox/a11y` puts "Skip to main content" first into `<body>` on every storefront page: hidden until it has the
focus, then shown at the top left. It leads to the page's own ConfigBox view, the one marked `data-cb-main` (the
view the request names); where none is marked (a view inside a WordPress page or a Magento block) to the first
ConfigBox view that is not a side block (`block*`, `chatadvisor`). The view gets `tabindex="-1"`, the id `cb-main`
if it has none, and `data-cb-skip-target`.

**Where the website has a skip link of its own, CBX adds none.** One skip link is enough, and two that both say
"Skip to main content" confuse. CBX stands back when the page has a link matching one of these selectors whose
`#target` is on the page and holds the ConfigBox view (or lies inside it):

| Selector | Whose |
|---|---|
| `#wp-skip-link` | WordPress block themes |
| `a.skip-link` | most WordPress classic themes, many others |
| `a.skiplink`, `a.skip-to-content`, `.skip-to-content > a` | common theme names |
| `a.visually-hidden-focusable[href^="#"]` | the Bootstrap 5 pattern |

Joomla's Cassiopeia brings no skip link (the plugin *System - Skip To* works in the administrator by default); a
Joomla template that has one usually matches a row above. Magento's adapter marks a theme's own skip link with
`data-cb-no-skip-link`. A host link whose target is missing, or lies beside the content (a link to the footer), does
not count - CBX then adds its own. Your theme's link is called something else? Name it before CBX's scripts run:

```html
<script>window.cbxSkipLink = { hostSelectors: ['a.my-theme-skip'] };</script>
```

The list itself is `HOST_SKIP_LINKS` of the module `configbox/a11y`.

| Hook | What |
|---|---|
| `.cb-skip-link` | The link. Restyle it in `custom.css`; it sits in a `.cb-content.cb-skip-link-host` of its own, so it has the tokens. |
| `[data-cb-skip-target]` | The view it leads to. |
| `cbx:skip-link-ready` | Event on `document` once the link is in place, `detail: { link, target }` - move it or point it elsewhere from `custom.js`. |
| `[data-cb-no-skip-link]` | Put it on any element of your template, or set `window.cbxSkipLink = false` before CBX's scripts, when your template brings a skip link of its own. |
| `window.cbxSkipLink.hostSelectors` | More selectors of host skip links CBX leaves the job to (above). |
| `cbx:skip-link-host` | Event on `document` when CBX left it to the host's link, `detail: { link, target }` (the host's link, the ConfigBox view). |
| `SKIP_TO_MAIN_CONTENT` | The text, through [language overrides](com_configbox_language_overrides.md). |

Pinned headers: the skip link's target and a field with a problem scroll to below a header your template pins
(`configbox/stickytop` measures it as `--cb-host-header-height`; a template that pins its header only on scroll
sets `window.stickyHeaderHeight`).

## When a form has something wrong

When "Place order" or "Request a quote" finds something missing or wrong - in the browser, or in the server's answer -
every such field gets its message under it (`aria-invalid`, `aria-describedby`, a warning sign before the words). The
first of them takes the focus and is scrolled into the middle of the window, below a pinned header; in a dialog the
dialog's body scrolls. The page does not jump to its top, and nothing is said a second time above the form. A problem that
belongs to no field ("Your cart is empty") is a notice right above the form's buttons, which takes the focus instead.

| Piece | Where |
|---|---|
| Script | `configbox/fielderrors`: `setMark(field, message)`, `focusFirstInvalid(scope)`, `focusField(field)`, `getInvalidFields(scope)`, `markRequired(scope)`, `showNotice(anchor, message)`, `showServerIssues(view, form, {anchor, mark})`. The same calls work in a form of your own: give each field an id and its message an element `<id>_error`. |
| Event | `cb-form-invalid` on the first field with a problem, bubbling, `detail: { field, fields }` (the field that took the focus, all fields with a problem). Listen on the form or on `document`, for tracking or to open a section of your own that hides the field. |
| The server's answer | A controller that sends the visitor back keeps the problems with `ConfigboxGuestAccount::keepIssues(array(array('field' => 'guest_email', 'message' => '...')))`; an entry without `field` becomes the notice. The page's view puts them into `data-field-issues` of its view element, and `showServerIssues()` marks the fields and moves the focus once the page is ready. In the dialog "Add to a quote" the answer's `guestIssues` and `buyerIssues` are shown the same way, without a reload. |
| Notice | `.cb-notice.cb-notice-danger.cb-form-notice[data-cb-form-notice]`, `role="alert"`, put before the anchor (the checkout: `.commerce2-place-order-row`; the quote request: `.commerce2-exit-actions`). |
| Texts | Each message is the field's own (`data-message-missing` / `data-message-invalid`). |
| Either of two | `data-required-unless="<id of the other field>"` next to `data-required="1"`: the field may stay empty once the other one is filled in, as the recipient does when a company is given. |
| Look | `.cb-error-text` (the field's message; the sign is the mask `--cb-error-icon`). |

**A summary at the top, if you want one.** Before 4.2 a box above the checkout and the quote request listed every problem
as a link and took the focus. It is still there to opt in: render the part in your override of
`commerce2checkout/default.php` (`$this->renderView('errorsummary')`) or `commerce2exit/self.php`
(`$this->renderPartOf('commerce2checkout', 'errorsummary')`), as the first thing in the form. Where the form has the box,
the scripts fill it and give it the focus as before (`showSummary()`, `hideSummary()`, `dropFromSummary()`; texts
`FORM_ERROR_SUMMARY_ONE`, `FORM_ERROR_SUMMARY_MANY`; look `.cb-error-summary`). Keep `[data-cb-error-summary]`,
`.cb-error-summary-title`, `.cb-error-summary-list`, `tabindex="-1"` and `data-text-one` / `data-text-many`.

## Announcements (live regions)

Screen readers hear what changes without the focus moving, once and politely. Keep the hooks when you override a
template, and do not add live regions of your own for the same thing: two regions say it twice.

| What is announced | Hook |
|---|---|
| A new total in the configurator | The price bar's `data-total-announcement` (part `pricebar`, KText `PRICEBAR_TOTAL_ANNOUNCEMENT`, `%s` = the amount). `configbox/configurator` reads `.cb-pricebar-amount` and says it through `configbox/pageloader::announce()` only when the total changed. |
| A new page of the configurator | `data-page-announcement` on `.cb-configurator-main` ("Step 2 of 3: Legs"); the page's heading takes the focus. |
| Your own message | `pageloader.announce(text)` (module `configbox/pageloader`): one shared polite region, `.cb-live-region`, outside the views. |
| A question's message | `#question-error-<id>` (part `validation_feedback`), tied to the field by `aria-describedby`. |
| Cart quantity, checkout payment | `.cb-cart-quantity-error`, `.commerce2-payment-message`. |

## Dialogs

Dialogs are Bootstrap 5 modals (`import bootstrap from 'bootstrap'`, never a global). Bootstrap keeps the focus inside while one is
open. When it closes and the focus would be lost, `configbox/a11y` gives it back to the control that had it when
the dialog opened - also for dialogs your script opens. Give a dialog of your own an `aria-labelledby` pointing to
its title, and a close button with a name (`aria-label` through KText).

## Your own template parts and question types

- Every control needs a name: a `<label for>`, `aria-label` or `aria-labelledby` (KText, so it is translated).
- A picture that says something needs `alt`; a picture beside its own words gets `alt=""`.
- Headings in order: a view's title is `h1` on a page of its own, sections `h2`.
- Do not show a state by colour alone: words, an icon or a border change with it.
- A custom question type: the input carries `aria-invalid` and `aria-describedby="question-error-<id>"` like the
  shipped ones (see [custom question types](com_configbox_custom_question_types.md)).

## Testing

The journeys suite checks the storefront: G07 goes from the skip link through configurator, cart and checkout with
the keyboard alone (with a store colour for the focus ring set in `custom.css`), G09 runs axe-core (WCAG 2.1 A and
AA) on every page of a purchase and fails on any critical or serious finding in CBX's markup. Run them against your
store after a template override: `BASE_URL=<your site> npx playwright test -c journeys/playwright.config.ts g07 g09`.
