# A line's selections on quote and order pages (folding)

> **Audience:** developers · **Scope:** how every HTML view lists a line's selections, the setting, mails and PDFs · **Last reviewed:** 2026-12-13

A configured line can carry dozens of selections. Every **HTML** view that lists them shows the
first *N* and folds the rest behind one button - "Show all 23 selections" / "Show fewer". Mails print
the first *N* and "and 17 more selections". Documents (PDFs) are never shortened.

## The pieces

| Piece | Where | Job |
|---|---|---|
| `ConfigboxSelectionList` | `helpers/selectionlist.php` | the number (`getLimit()`), `split()` into shown / more / total, ids and class names, `renderList()` / `renderToggle()`, the mail's "and K more" text, `fromLineConfigs()` for Commerce 2 line-config rows |
| `ConfigboxViewSelectionlist` | `views/selectionlist/` | the partial. Template `default` = a whole `<ul>` list plus its button; `toggle` = only the button, for views whose selections are table rows; `toggle_button` = the button itself, shared by both |
| `configbox/selectionlist` | `assets/javascript/selectionlist.js` | one delegated click listener on `document`: flips `aria-expanded`, the label, and the `cb-selections-collapsed` class on the element named by `aria-controls`. Stamps `<html data-cb-selection-list="1">` when bound (the specs wait for it) |
| CSS | `assets/css/general.css` | `.cb-selections-collapsed .cb-selection-extra { display: none }` and the link-style button (tokens `--cb-link`, `--cb-link-hover`) |
| Setting | `selections_shown_limit` in the Commerce settings store (`#__cbx_commerce2_sysvar`) | Settings → "Quote and order pages". Default 6, 0 = all, 0-999. No column, no migration: the field uses `loadValue` / `storeValue` (`ConfigboxCommerce2SettingsFields`) |

### Markup contract

The page is printed **folded**: the folded items carry `cb-selection-extra` inside an element with
`cb-selections-collapsed` and an id; the button (`.cb-selections-toggle`, a native `<button>`) has
`aria-expanded="false"` and `aria-controls="<that id>"`. Nothing jumps when the script arrives, and
lists injected later (the back office's XHR views, the cart's and order's modals) need no init.

Without JavaScript a `<noscript><style>` (printed once per request by the view) shows every item and
hides the button.

Why a button and not `<details>`: half of the places are **table rows** (the classic position view and
the cart's details), which `<details>` cannot wrap; and with `<details>` "Show fewer" would sit
between the shown and the folded items instead of under the list. One mechanism, one look,
everywhere.

## Where it is used

| View | Where the user sees it | Variant |
|---|---|---|
| `views/quote/tmpl/default.php` | back office, Commerce 2 quote (lines card) | list; also prints the line's configuration code above it |
| `views/commerce2quote/tmpl/default.php` | customer area and partner area quote page | list; configuration code above it when `show_configuration_code` is on |
| `views/commerce2order/tmpl/default.php` | customer area and partner area order page | list; same code rule |
| `views/position/tmpl/default.php`, purpose `popup` | the order's **Details** in the classic order record: checkout confirmation, the customer's order history (`userorder`), the back office's classic order | table rows + toggle row |
| `views/position/tmpl/default.php`, purpose `emailNotification` | order overview in notification mails (`observers/notifications/elements/order_overview.html.php`) | first *N* rows, then "and K more selections"; the customer's mail links to the order page (`ConfigboxAccountSecurityMail::storefrontUrl()` of `view=userorder`), the store's has no link |
| `views/position/tmpl/default.php`, purpose `quotation` | quotation PDF, order slip PDF | **complete**, never folded |
| `views/cart/tmpl/positions.php` | the cart's **Details** modal | table rows + toggle row |

**Never shortened:** `views/commerce2quotepdf` (Commerce 2 quote and order PDFs), the classic
quotation and slip (position purpose `quotation`), the invoice (lists no selections). JSON surfaces
(runtime API, MCP, advisor, agent hand-off) are data, not views - untouched.

**Not there:** the back office's Commerce 2 sales order (`views/salesorder`) lists no lines at all,
so there is nothing to fold.

A line's selections are filtered to the ones shown in summaries (`show_in_overviews` /
`showInOverviews`) **before** they are counted, so "Show all N" counts only what can be shown.

## Using it in a new view

```php
// A list
echo ConfigboxSelectionList::renderList($items, array('listClass' => 'my-list-classes'));
// $items: array('label' => plain text or '', 'valueHtml' => HTML-safe value)

// Table rows
$split = ConfigboxSelectionList::split($rows);          // shown, more, total
$id = count($split['more']) ? ConfigboxSelectionList::newId() : '';
// <table id="$id" class="... ConfigboxSelectionList::collapsedClass()">, folded rows get extraClass(),
// then a row with ConfigboxSelectionList::renderToggle($id, $split['total'])
```

For a PDF or a mail, pass limit `0` to `split()` (or show `shown` plus `getMoreText()` in a mail).

## Tests

`tests/specs/frontend/selections-folding.spec.ts` (SEL-01 … SEL-08).
