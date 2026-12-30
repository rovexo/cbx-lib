---
description: "The Commerce sales partner area for designers, screen by screen: applying, waiting, declined and paused states, the approved area's frame and tabs (Overview, Quotes, Orders, Customers with the Add a customer dialog, Company with conditions, territories, colleagues and the Edit company details dialog, Agent activity, AI agents, Account), the quotes-only partner, the invitation page, messages, phone layout and settings."
---

# Sales partner area

Where a sales partner (a reseller or dealer) applies, and once approved, quotes and orders for its
own customers, follows what it earns and manages its colleagues. It is one view with eight tabs, and
each tab is a screen of its own, with its own address. US-6a.1 to US-6a.6.

| | |
|---|---|
| **Views** | `commerce2partner` (every tab, and the application page for guests, `commerce2partnerrequest`), `invitation`; the Agent activity, AI agents and Account tabs are the same parts as in the [customer area](customer-area.md) |
| **Addresses** | `partner-area`, then `/quotes`, `/orders`, `/customers`, `/company`, `/activity`, `/ai-agents`, `/security` |
| **Reached from** | **Become a sales partner** on the [sign-in page](classic-quotes-and-account.md#sign-in) and in the website's links, [sign-in](classic-quotes-and-account.md#sign-in) itself (the partner area is the first stop after signing in), the back links of the [quote](quote-and-order.md#the-quote) and [order](quote-and-order.md#the-order) pages, [the invitation page](#the-invitation-page); see [How it connects](#how-it-connects) |
| **Also has** | [Saved carts](customer-area.md#saved-carts), the same list as in the customer area |
| **Leads to** | The [quote](quote-and-order.md#the-quote) and [order](quote-and-order.md#the-order) pages and the quote PDFs, the [product list](product-list.md) (**Configure a product**), [sign-in](classic-quotes-and-account.md#sign-in) for guests, the store's home (**Log out**) |
| **Exists when** | Commerce is on and **Turn on sales partners** (with the licence's portal add-on). Otherwise "This store does not work with sales partners". |
| **Look** | Storefront design: the tokens and components of `storefront.css`, light and dark, with the areas' own parts (frame, tabs, tiles, lists, forms; the `c2p-*` classes) in `commerce2-partner.css`. The invitation page adds `invitation.css`. |
| **Templates** | The frame: `views/commerce2partner/tmpl/default.php` (the states before the area, the head `portal_head.php` (`header.c2p-portal-head`), then the part `tab_<tab>.php`) and the tab row `tabs.php` (through `ConfigboxStorefrontCommerceHelper::renderAreaTabs()`); `quotedialog.php` (+ `quotedialog_customer.php`, `quotedialog_reference.php`) is the configurator's "Add to a quote" dialog. Each tab: see its block; every part and what it reads: [Parts and what they read](#parts-and-what-they-read). Invitation: `views/invitation/tmpl/default.php` |
| **Root element** | `div.cb-content.kenedo-view.view-commerce2partner.commerce2-partner-view.commerce2-partner-state-<state>` (`signed_out`, `visitor`, `none`, or the partner's status `pending`, `approved`, `rejected`, `suspended`); no class per tab. Frame parts `.c2p-portal-head`, `.c2p-tabs.c2p-area-tabs`. Each tab: see its block |
| **Styles** | `assets/css/storefront.css` (tokens, `cb-*` components), `assets/css/commerce2-partner.css` (the areas' parts, scoped to `.commerce2-partner-view`, on the tokens), `assets/css/accountsecurity.css`, `tom-select.bootstrap5.css`; the Agent activity tab adds `assets/css/agent-activity.css`, the invitation page `assets/css/invitation.css` |
| **Scripts** | On every tab: `configbox/signout::initSignOut`, `configbox/storefrontarea::initTabsEach` (tab row), `configbox/xhrforms::initXhrForms`, `configbox/formissues::initEach`. The view also loads the modules its tabs need (the full list is in [Technical details](#technical-details)); each tab: see its block |
| **Requests** | Page: `option=com_configbox&view=commerce2partner&tab=<tab>` (no `tab` for Overview). The area's own forms post to its address (`tab=apply`, or the tab with an `act=`); the Agent activity, AI agents and Account tabs send to their own controllers. Each tab: see its block. The configurator's dialog: `controller=commerce2partner&task=getQuoteDialog`, `putConfigurationInQuote`, `findCustomers` |
| **Data** | The frame's: `state`, `tab`, `tabs`, `partner` (a `#__cbx_company` row), `rates`, `earnings`, the filters and their labels. Each tab: see its block. See [Data](#data) |
| **Texts** | Frame `COMMERCE2_PARTNER_*`, tab row `COMMERCE2_AREA_TABS_*`; each tab: see its block. Most with an English default; override in `language_overrides/<tag>/overrides.ini` |

Pictures taken in a demo store, in light and dark
(the docs show the one that matches your reading theme). They show a supervisor of an approved
partner unless a caption says otherwise; names and e-mail addresses are demo data. The pictures show the area before its redesign moved it into the storefront design; new ones follow.

## Questions for this screen

Ask these after the [nine questions](../com_configbox_storefront_design.md#1-questions-to-ask-before-designing-a-screen)
about the store. If nobody answers, use the defaults in brackets.

1. What is the state of the **application**: none yet, waiting, declined, paused or approved? *(approved)*
2. Which **tab**? Design the frame once, then the tab. *(Overview)*
3. Is the person an employee or a supervisor of the sales partner? *(supervisor)*
4. May the partner **place orders**, or only request quotes? Is its pricing automatic or manual?
   *(places orders, automatic)*
5. Does the partner earn a **commission** or a share of the overage? *(a commission)*
6. Must the partner **name its customers**? *(yes)*
7. Are **sales territories** turned on? *(no)*
8. May partners connect their own **AI assistant**? *(no: the tabs AI agents and Agent activity are missing)*

The wording of this screen, text by text: [Default texts](texts/partner-area.md).

## States before the area

| | |
|---|---|
| **Address** | `partner-area` (`view=commerce2partner`) for a signed-in person; the application page for guests `partner-account-request` (`view=commerce2partnerrequest`), which sends an approved partner on to the area |
| **Who sees it** | Everybody who is not (yet) in an approved sales partner. A guest on `partner-area` is sent to sign-in first |
| **View** | `commerce2partner` (`ConfigboxViewCommerce2Partner`); the application page has no view class of its own: `ConfigboxControllerCommerce2partnerrequest` renders the same view with `visitorMayApply` and `pageLink` set |
| **Templates** | The top of `views/commerce2partner/tmpl/default.php`: the introduction with the three steps (shown for every state but `approved`), the status card, and the application form |
| **Root element** | `.commerce2-partner-state-<state>` (`signed_out`, `visitor`, `none`, `pending`, `rejected`, `suspended`); parts `header.c2p-hero` with `ol.c2p-steps` (`li.is-current`, `li.is-done`), `.c2p-sign-in`, `.c2p-status.c2p-status-<state>`, `form.commerce2-partner-apply-form` (`.c2p-section-<section>`, `.c2p-field-<name>`, `.is-required`, `.is-invalid`, `.c2p-field-error`), `blockquote.commerce2-partner-decision-note` |
| **Scripts** | `configbox/xhrforms::initXhrForms` (the form carries `data-xhr-form`), `configbox/formissues::initEach`, `configbox/customerform::initCustomerForm` (the searchable country select) |
| **Requests** | **Send application** posts to `view=commerce2partner&tab=apply` (`urlApply`); `ConfigboxControllerCommerce2Partner::apply()` takes it, with `from=request` from the application page. **Sign in** / **Login** lead to `urlLogin` |
| **Data** | `state`, `employee` (the person's request), `partner` (its `decision_note` when paused); the form: `sections`, `fieldsBySection`, `values`, `countries`, `fieldErrors`, and on the application page `accountValues`, `isRequestPage`. From `prepareApplication()`; the fields are the `ConfigboxModelCompany` properties that carry an `applicationField` entry. See [Data](#data-states-before-the-area) |
| **Texts** | `COMMERCE2_PARTNER_*` (steps, states, form), `COMMERCE2_LABEL_*`, `TIMEZONE_FIELD_*`; the field labels come from the company model's property labels |

| Variant | Visitor | Content |
|---|---|---|
| `partner-signed-out` | Guest | The sign-in page, with "Become a sales partner" under it |
| `partner-apply` | Signed in, never applied | The application form ("What the application asks for" sets its fields) |
| `partner-pending` | Applied | The introduction, then "We have your request and will get back to you. Until then you can use the shop as a regular customer." and "Your company, as you told us: …" |
| `partner-declined` | Declined | "We could not accept your request." with the store's note and **Apply again** |
| `partner-paused` | The company is paused | "The sales partner account of your company is paused." and the note |
| `partner-approved` | Approved | The area, below |

![The application page: an introduction with the steps Apply, We get back to you, Start selling; then the form with Your account and Your company.](img/partner-request-1440.webp)

*The application page · wide screen, 1440 px*

![The application page on a phone.](img/partner-request-390.webp)

*The application page · phone, 390 px wide*

The **application page** for guests (`commerce2partnerrequest`) has the introduction, the three steps
"Apply", "We get back to you", "Start selling", and the shop account in the same form. Flow:
[Becoming a sales partner](flows.md#becoming-a-sales-partner).

![The pending state: the introduction "Become a sales partner" with its three steps, and under it a box with the applicant's name, "We have your request and will get back to you…" and the company name they gave.](img/partner-pending-1440.webp)

*The pending state · wide screen, 1440 px*

### Interactions

Before approval there is only the application. It is sent without a page load for a signed-in
person; for a guest the page loads again once the account exists.

| Control | What happens | Feedback | Afterwards | Phone |
|---|---|---|---|---|
| Opening the area's address as a guest (`partner-signed-out`) | The server sends the guest to sign-in with "Please sign in to apply or to get to your customers." | None | [Sign-in](classic-quotes-and-account.md#sign-in), then back to the area in the state that fits | Same |
| **Sign in** ("Have an account already?", application page) | As **Login**, coming back to the application page | Normal link | [Sign-in](classic-quotes-and-account.md#sign-in) | Same |
| **Send application** ("Apply as a sales partner", or "Apply again" when declined) | Sends the application; on the application page for guests it makes the shop account at the same time | Spinner; fields checked: "Please enter your first name.", "That e-mail address is not valid.", "The two passwords are not the same.", "There is an account with this e-mail address already. Please sign in and send your application from there." | "Thank you. We have received your application and will get back to you."; the page shows the pending state. A guest's page loads again, now signed in | Full-width button |

Fields marked "needed for your application" are required; which ones exist follows **What the
application asks for**. A refusal without a field reads "Your application could not be saved. Please
try again."

## The frame, on every tab

1. **Header**, one line: "Partner area" with the company name beside it (a long one is cut with "..." and
   stands in full in its `title`), and on the right **Configure a product**. **Log out** stands at the end of the
   Account tab, with "Signed in as". A person's role is on the [Company](#company) tab, in "Accounts in this company".
2. **Tabs**: Overview, Quotes, Orders, Customers, Company, Agent activity; AI agents and Account
   where switched on. No counts on tabs. On a phone the row becomes one button with a list, as in
   the [customer area](customer-area.md#the-frame-on-every-tab).
3. **The tab.**

Quotes and Orders show the newest 25 with **Show more**, which adds 25 at a time; their search and
filters work over all of them. On a phone the filter bars of Quotes, Orders and Customers fold behind one
**Filter** button. Quotes made by an AI agent carry an author line.

### Interactions

Each tab is a page of its own with its own address; switching tabs loads the page, and Back goes to
the tab before.

| Control | What happens | Feedback | Afterwards | Phone |
|---|---|---|---|---|
| A tab in the row | Loads the tab | The current tab is marked (`aria-current="page"`) | That tab | Below 768px the row gives way to the tab button |
| **More** | Opens the list of tabs that did not fit; the current tab stays in the row | `aria-expanded` on the button | ↓ and ↑ open it and move through it, Home and End jump to the ends; Esc closes it and puts the focus back on the button; a click elsewhere or tabbing out closes it | Not used |
| The tab button | Names the current tab and opens the list of every tab; read out with "show all pages" | As **More** | As **More** | Always below 768px; wider too when fewer than three tabs fit |
| **Log out** (end of the Account tab) | Signs out | Disabled, reads "Logging out..." | The store's home page, also when the request failed | Last entry of the tab button's list |
| **Configure a product** | Loads the product list set for partners, else the shop's list for continue shopping | Normal link | [Product list](product-list.md); a configuration goes into a quote through "Add to a quote" in the [configurator](configurator.md) | Same |
| Any tab, while the store requires a second sign-in step that is not set up | The server sends the person to the Account tab | None | [Account](#account), with "Protect your account" | Same |

**Forms on every tab.** A form that changes something is sent without a page load. Where a row says
"Asks", the browser's confirm box comes first. A field typed in is checked as it is left, every field
again on sending
("Please fill in this field.", "That e-mail address is not valid."), with "One field needs your
attention - it is marked below." or "%s fields need your attention - they are marked below." above
the form and the focus on the first marked field. While sending, the button shows a spinner
(`aria-busy`), a form with fields says "Saving...", and it cannot be sent twice. The server's
refusals are marked at their fields; one without a field shows above the form, or for a one-button
action in a red notice at the foot of the window ("That did not work. Please try again." without a
reason). Once saved the tab is fetched again and replaces the old one in place, and the server's
sentence shows for five seconds at the foot of the window (`role=status`). A quote or order that is
not the partner's lands back on the list with "That quote is not available to you." or "That order
could not be found."

## Overview

| | |
|---|---|
| **Address** | `partner-area` (`view=commerce2partner`, no `tab`, or `tab=overview`) |
| **Who sees it** | Every person of an approved sales partner. An employee who sees only their own documents sees their own quotes, orders and earnings |
| **View** | `commerce2partner` (`ConfigboxViewCommerce2Partner`) |
| **Templates** | `views/commerce2partner/tmpl/tab_overview.php`, with `list_quotes.php` (the table it shares with the Quotes tab) and the currency tile `views/commerce2customer/tmpl/currency_tile.php` (`renderPartOf()`) |
| **Root element** | `section.c2p-tiles.commerce2-partner-overview` (`.c2p-tiles-with-currency` with the currency tile): `a.c2p-tile` (`.is-waiting`), `.c2p-tile-figure`, `.c2p-tile-label`, `.c2p-tile-earnings` with `.c2p-tile-note`; then `section.cb-card.c2p-card` with `.c2p-card-head` and `table.c2p-table.cb-line-cards.commerce2-partner-quotes-table` (`tr.commerce2-partner-quote-row.status-<status>`, `.c2p-quote-deal`, `.c2p-quote-earnings`, `.c2p-quote-pdf`), or `p.c2p-empty` |
| **Scripts** | Only the frame's: nothing on this tab sends anything |
| **Requests** | None; links only (the tabs, the quote pages `tab=quotes&quote_id=<id>`, the PDFs `&act=pdf`, the Company tab at `#commerce2-currency-form`) |
| **Data** | `stats` (four counts), `quotes` (the latest five, `#__cbx_quote` rows) with `quoteUrls` and `quotePdfUrls`, `currencyTile`, `urlCurrencyCard`, and the frame's `earnings`, `rates`, `dealStatusLabels`, `dealStageTitles`; from the `overview` part of `preparePortal()`. See [Data](#data-overview-quotes-and-orders) |
| **Texts** | `COMMERCE2_PARTNER_*` (tiles, Latest quotes), `COMMERCE2_STORE_*` (quote columns), `DEAL_*` (Your deal), `CURRENCY_TILE_*` |

![The partner Overview: the title "Partner area", the company name and Configure a product on one line, the tab row, then the tiles Open quotes, Waiting for our prices, Orders, Customers, Preferred currency with See details, and a wide tile "Earned on your orders" with "10 % commission · 50 % of the overage"; then Latest quotes with Quote, Customer, Status, Your deal (badge Open, the stage, "Close by…"), Net total, You earn, Valid until, View and PDF.](img/partner-overview-1440.webp)

*The partner Overview · wide screen, 1440 px*

- Tiles: **Open quotes**, **Waiting for our prices** (highlighted while a quote waits for the
  store's price), **Orders**, **Customers**, the **Preferred currency** with **See details**, and the
  wide tile **Earned on your orders** ("x % commission · y % of the overage"). Where refunds took commission back it is what is left, and a line says how much was deducted.
- **Latest quotes**, five, with **All quotes**.

A **quotes-only partner** (the company record's **May place orders** is off) has the same tabs. It
raises quotes, the customer orders; until then its earnings read € 0.00. A quote whose price the
store sets by hand shows "Price requested", "follows" for the total and dashes for You earn and Valid
until:

![The Overview of a quotes-only partner: the tile "Waiting for our prices" highlighted, no orders, earnings € 0.00, and a quote with "Price requested", the total "follows" and dashes for You earn and Valid until.](img/partner-overview-quote-only-1440.webp)

*The Overview of a quotes-only partner · wide screen, 1440 px*

![The partner Overview on a phone: the tab button, Configure a product, then the tiles two per row, the earnings tile full width, quotes as cards.](img/partner-overview-390.webp)

*The partner Overview · phone, 390 px wide*

### Interactions

The Overview only leads elsewhere; nothing changes data here.

| Control | What happens | Feedback | Afterwards | Phone |
|---|---|---|---|---|
| Tile **Open quotes** or **Waiting for our prices** | Loads the Quotes tab | **Waiting for our prices** is highlighted (`.is-waiting`) while a quote waits | [Quotes](#quotes) | Two per row |
| Tile **Orders**, **Customers** | Loads the tab | Normal link | [Orders](#orders), [Customers](#customers) | Two per row |
| Tile **Preferred currency** (**See details**, or **Change** where the person may change it) | Loads the Company tab at "Your company's currency" | Hovering shows the currency's name | [Company](#company), the card scrolled to below the sticky header | Two per row |
| Tile **Earned on your orders** | Nothing: it is not a link | – | – | Full width |
| A quote number, **View** | Loads the quote page | Normal link | [The quote](quote-and-order.md#the-quote); **Back** returns to this tab | Each quote is a card |
| **PDF** | Opens the quote's PDF in a new browser tab | None | The area stays open | Same |
| **All quotes** | Loads the Quotes tab | Normal link | [Quotes](#quotes) | Same |

## Quotes

| | |
|---|---|
| **Address** | `partner-area/quotes` (`view=commerce2partner&tab=quotes`), filters and `show` (how many rows) in the query; a quote is `tab=quotes&quote_id=<id>` |
| **Who sees it** | Every person of an approved sales partner; an employee who sees only their own documents sees only the quotes they raised |
| **View** | `commerce2partner` (`ConfigboxViewCommerce2Partner`) |
| **Templates** | `tab_quotes.php`, with `list_filters.php` (the filter bar, from `getDocumentFilterBar('quotes')`), `list_quotes.php` (the table it shares with the Overview) and `views/commerce2customer/tmpl/list_paging.php` (the count and **Show more**) |
| **Root element** | `section.cb-card.c2p-card.commerce2-partner-quotes`: `form.c2p-filters.commerce2-partner-quotes-filters` (`.c2p-filter-search`, `.c2p-filter-customer`, `.c2p-filter-status`, `.c2p-filter-deal_status`, `.c2p-filter-stage`, `.c2p-filter-button`; on a phone `button.c2p-filter-toggle` with `.c2p-filter-count`, the fields in `div.c2p-filters-fields`), `table.commerce2-partner-quotes-table[data-list="quotes"]` as on the Overview with rows `id="commerce2-quote-row-<id>"`, then `div.c2p-list-more` (`p.c2p-list-count`, `a.c2p-list-more-btn`) and `p.c2p-list-more-status`; or `p.c2p-empty.commerce2-partner-quotes-empty` |
| **Scripts** | `configbox/storefrontarea::initFilterSelectsEach` (the filters become searchable selects), `::initFilterFoldEach` (the phone's **Filter** button), `::initListMoreEach` (**Show more**) |
| **Requests** | **Show** is a GET form to the tab with `filter_q`, `filter_customer`, `filter_status`, `filter_deal_status`, `filter_stage`; **Show more** links to the same with `show` 25 higher (`getListUrl()`), which the script fetches with `output_mode=view_only`. A quote's page and PDF: `tab=quotes&quote_id=<id>` (`&act=pdf`), passed on to `ConfigboxControllerCommerce2Quotes` |
| **Data** | `quotes` (the newest 25, or as many as `show` asks for, at most 1000: `#__cbx_quote` rows) with `quoteUrls`, `quotePdfUrls`; `paging` (`total`, `shown`, `urlMore`); `customers` (for the Customer filter); the frame's `filters`, `quoteStatusLabels`, `dealStatusLabels`, `dealStageTitles`; from the `quotes` part of `preparePortal()`, `loadQuotes()`, `filterSql()`, `dealFilterSql()`. See [Data](#data-overview-quotes-and-orders) |
| **Texts** | `COMMERCE2_PARTNER_FILTER_*`, `COMMERCE2_PARTNER_*`, `COMMERCE2_STORE_*` (columns, statuses), `DEAL_*`, `COMMERCE2_FILTER_TOGGLE`, `COMMERCE2_FILTER_ACTIVE_COUNT`, `COMMERCE2_LIST_SHOWING`, `COMMERCE2_LIST_SHOW_MORE`, `COMMERCE2_LIST_LOADING` |

![The partner Quotes tab: filters Search, Customer, Status, Your deal, Stage and Show; a long table with Quote, Customer, Status, Your deal, Net total, You earn, Valid until, View and PDF.](img/partner-quotes-1440.webp)

*The partner Quotes tab · wide screen, 1440 px*

- **Filters**: "Number, reference or customer", **Customer**, **Status** (the quote statuses, as in
  the [customer area](customer-area.md#quotes)), **Your deal** (Open, Won, Lost), **Stage** (Qualified, Offer sent, Negotiation, Verbal
  agreement), **Show**. The deal filters exist on this tab only.
- **Columns**: number (and reference), customer ("Not disclosed" where the partner may withhold it),
  status, **Your deal** (the badge, the stage, "Close by %s"), net total, **You earn**, valid until,
  View and PDF.

![The partner Quotes tab on a phone: a Filter button that opens the five filters, then each quote as a card.](img/partner-quotes-390.webp)

*The partner Quotes tab · phone, 390 px wide*

### Interactions

The filter bar is always there. It is a plain form: **Show** loads the tab with the filters in the
address, so Back returns to the list before. The newest 25 quotes show, and **Show more** adds 25 at a
time; search and filters look at all of them.

| Control | What happens | Feedback | Afterwards | Phone |
|---|---|---|---|---|
| **Search** | Typing only, until **Show** or Enter | Placeholder "Number, reference or customer" | – | Full width |
| **Customer**, **Status**, **Your deal**, **Stage** | Searchable selects; "All customers", "Every status", "All deals", "Every stage" take a filter off | The select's own list | – | Full width, stacked |
| **Show** | Loads the tab with `filter_q`, `filter_customer`, `filter_status`, `filter_deal_status`, `filter_stage` | Normal page load | The filtered list, or "No quotes to show." | Full width |
| **Filter** | Opens or closes the filter fields | `aria-expanded`; the number of filters in use (search, and each select not at its first option) beside the word | Opened, the focus goes into the first field. The fold starts closed, also with filters in use | Below 576px only; without the script the fields stay open |
| **Show more** | Adds the next 25 under the list without loading the page (the longer list, filters kept, is fetched and its new rows are put under the old ones) | "Loading…" on the busy button; then "Showing 50 of 140", read out by the status line | The focus goes to the first new row's link; the address names the longer list. The button is gone once all are shown. Without the script, or when the fetch fails, the longer list opens as a page at the first new row | Full width |
| A quote number, **View** | Loads the quote page | Normal link | [The quote](quote-and-order.md#the-quote); **Back** returns to this list as it was filtered | Each quote is a card |
| **PDF** | Opens the PDF in a new browser tab | None | The list stays open | Same |

## Orders

| | |
|---|---|
| **Address** | `partner-area/orders` (`view=commerce2partner&tab=orders`), filters and `show` in the query; an order is `tab=orders&order_id=<id>` |
| **Who sees it** | Every person of an approved sales partner; an employee who sees only their own documents sees only their own orders |
| **View** | `commerce2partner` (`ConfigboxViewCommerce2Partner`) |
| **Templates** | `tab_orders.php`, with `list_filters.php` (from `getDocumentFilterBar('orders')`), `list_orders.php` and `views/commerce2customer/tmpl/list_paging.php` |
| **Root element** | `section.cb-card.c2p-card.commerce2-partner-orders`: `form.c2p-filters.commerce2-partner-orders-filters`, `table.c2p-table.cb-line-cards.commerce2-partner-orders-table[data-list="orders"]` (`tr.commerce2-partner-order-row#commerce2-order-row-<id>`, `.c2p-order-host-number`, `.c2p-order-host-total`, `.c2p-order-earnings`), `div.c2p-list-more` and the phone's fold as on Quotes, or `p.c2p-empty.commerce2-partner-orders-empty` |
| **Scripts** | `configbox/storefrontarea::initFilterSelectsEach`, `::initFilterFoldEach`, `::initListMoreEach` |
| **Requests** | **Show** is a GET form to the tab with `filter_q`, `filter_customer`, `filter_status`; **Show more** adds `show`, as on Quotes. An order's page: `tab=orders&order_id=<id>`, passed on to `ConfigboxControllerCommerce2Order` |
| **Data** | `orders` (the newest 25, or as many as `show` asks for: `#__cbx_order` rows with `customer_name`), `paging`, `orderUrls`, `hostOrderRefs` and `hostCharges` (orders a host shop such as Magento placed), `customers` (for the filter), the frame's `filters` and `orderStatusLabels`; from the `orders` part of `preparePortal()`. See [Data](#data-overview-quotes-and-orders) |
| **Texts** | `COMMERCE2_PARTNER_*` (columns, filters, "paid"), `COMMERCE2_STORE_*` (status, totals, number in the shop) |

![The partner Orders tab: filters Search, Customer and Status; the table Order no., Customer, Status with "paid", Net total, You earn, Date and View.](img/partner-orders-1440.webp)

*The partner Orders tab · wide screen, 1440 px*

Filters: search, customer, status (Pending, Confirmed, Partly shipped, Shipped, Completed, Cancelled). Columns:
order number (and reference), customer, status with "paid", net total, **You earn**, the order date,
and **View**; orders have no PDF link here.

The column **Delivery** is there while at least one order on the page has a parcel: the state of the order's parcels as a badge,
with the expected day or how many have arrived, or "Not shipped yet" (`td.c2p-order-delivery`; `$this->shipmentsByOrder`, drawn by the service
`ShipmentListCell`, see [Where people see them](../cbx_carriers_and_shipments.md#where-people-see-them)).

### Interactions

The Orders tab filters like the Quotes tab, with fewer filters, and also shows the newest 25 with
**Show more** and the phone's **Filter** button.

| Control | What happens | Feedback | Afterwards | Phone |
|---|---|---|---|---|
| **Search**, **Customer**, **Status**, **Show** | Load the tab with `filter_q`, `filter_customer`, `filter_status` | Normal page load | The filtered list, or "No orders to show." | Full width |
| An order number, **View** | Loads the order page | Normal link | [The order](quote-and-order.md#the-order); its back link returns here | Each order is a card |

## Customers

| | |
|---|---|
| **Address** | `partner-area/customers` (`view=commerce2partner&tab=customers`); the empty form `&act=new`, a customer in the form `&customer_party_id=<id>` (both at `#commerce2-partner-customer-form`) |
| **Who sees it** | Every person of an approved sales partner: the customers of the company and their own |
| **View** | `commerce2partner` (`ConfigboxViewCommerce2Partner`) |
| **Templates** | `tab_customers.php` (list and customer form), with `list_filters.php` (from `getCustomerFilterBar()`) and `customer_field.php` (e-mail, phone, VAT ID, one at a time); the address's postal code, city, country, state and county come from `views/commerce2partner/tmpl/address_place.php` through `ConfigboxStorefrontCommerceHelper::renderAddressPlaceFields()` |
| **Root element** | `section.cb-card.c2p-card.commerce2-partner-customers`: `a.button-commerce2-partner-add-customer` (`data-form-modal`), `form.commerce2-partner-customers-filters`, `table.commerce2-partner-customers-table` (`tr.commerce2-partner-customer-row`, `a.commerce2-partner-customer-quotes`, `a.commerce2-partner-customer-orders`, `a.button-commerce2-partner-edit-customer`), or `p.commerce2-partner-customers-empty`, `p.commerce2-partner-customers-none-match`; then `form#commerce2-partner-customer-form.c2p-form.commerce2-partner-customer-form` (`.is-wanted` when asked for), which the dialog shows |
| **Scripts** | `configbox/formmodal::initFormModals` (the dialog), `configbox/xhrforms::initXhrForms`, `configbox/storefrontarea::initFilterSelectsEach`, `initFilterFoldEach` (the phone's **Filter** button) and `initFormJumpEach`, `configbox/customerform::initCustomerForm` and `initAddressSelectsEach` (the cascading address selects) |
| **Requests** | Filters: a GET form with `filter_q`, `filter_type`, `filter_activity`, `filter_country`. **Save**: POST to `tab=customers&act=save` (`urlSaveCustomer`), which `ConfigboxControllerCommerce2Partner::saveCustomer()` handles, with `customer_party_id`, `address_id`, `customer_*` and `address_*` fields |
| **Data** | `customers` and `listedCustomers` (`#__cbx_party` rows with four counts), `customerAddresses`, `customerFilters`, `customerCountries`, the form's `editCustomer`, `editAddress`, `customerFieldModes`, `customerAddress`, `showCustomerForm`, and the URL maps; from the `customers` part of `preparePortal()` and `customerMatchesFilters()`. See [Data](#data-customers) |
| **Texts** | `COMMERCE2_PARTNER_*` (list, filters, form), `COMMERCE2_ADDRESS_*`, `CURRENCY_PREFERRED_*`, and the plain keys `Name`, `Email`, `Phone`, `Country`, `Save`, `Cancel`, `Edit` |

![The Customers tab: "Your customers" with Add a customer; filters Search ("Name, e-mail or phone"), Customer type, Quotes and orders, Country and Show; the table Customer, Contact, Address, Quotes, Orders (counts are links) and Edit; under it the form "Add a customer".](img/partner-customers-1440.webp)

*The Customers tab · wide screen, 1440 px*

- **Your customers** with **Add a customer**. Filters: search, **Customer type** (Company,
  Personal account), **Quotes and orders** (With open quotes, With open orders, No quote or order
  yet), **Country**.
- Columns: customer, contact, address, quotes and orders (the counts link to the filtered lists),
  **Edit**.
- **Add a customer** / **Change customer** opens a dialog (and the same form sits under the list):
  customer type, name, e-mail, phone, VAT ID, preferred currency, address. "Your customer gets no
  login and no e-mail from us. The details are used on the quotes and orders you raise for them."

![The Add a customer dialog over the dimmed page: Customer type, Name, Email, Phone, VAT ID, Preferred currency, Address lines, ZIP Code, City, Country, Save and Cancel.](img/partner-customer-dialog-1440.webp)

*The Add a customer dialog over the dimmed page · wide screen, 1440 px*

### Interactions

Customers are kept by the partner only: saving one sends nothing to the customer.

| Control | What happens | Feedback | Afterwards | Phone |
|---|---|---|---|---|
| **Search**, **Customer type**, **Quotes and orders**, **Country**, **Show** | Load the tab with `filter_q`, `filter_type`, `filter_activity`, `filter_country` (Country only when customers have countries) | Normal page load | The filtered list, or "No customer matches these filters." | Full width |
| A count under **Quotes** or **Orders** | Loads that tab filtered to the customer (`filter_customer`) | Normal link | [Quotes](#quotes) or [Orders](#orders) | Same |
| **Add a customer** | Opens the empty form "Add a customer" in a dialog over the tab | The link shows a spinner while the form loads; the first field takes the focus | See the dialog below | The dialog fills the screen below 576px |
| **Edit** on a row | Opens the form "Change customer", filled, in the same dialog | As **Add a customer** | See the dialog below | Same |
| **Save** (the form under the list, or in the dialog) | Saves the customer and the address | Spinner and "Saving..."; "A customer needs a name.", "Some details of the customer are missing." | "The customer was saved."; the list shows it | Full-width button |
| **Cancel** (the form under the list, while changing) | Loads the tab without the customer | Normal link | The empty form | Same |

**The customer dialog** does not close on a click beside it; **Cancel**, the close button and Esc
close it, and the focus goes back to the link that opened it. What the server refuses is marked in
the dialog, which stays open; "The customer could not be saved." when nothing is marked. Once saved
the dialog closes, the tab is replaced, and the focus lands on the same customer's **Edit** (or on
**Add a customer**). Without the area's script both links load the tab with the form under the list.

## Company

| | |
|---|---|
| **Address** | `partner-area/company` (`view=commerce2partner&tab=company`); the invite form `&act=invite` (at `#commerce2-partner-invite-form`), a colleague's role form `&colleague_party_id=<id>` (at `#commerce2-partner-colleague-form`); the currency card `#commerce2-currency-form` |
| **Who sees it** | Every person of an approved sales partner; the colleague tools and the invitation form only a supervisor |
| **View** | `commerce2partner` (`ConfigboxViewCommerce2Partner`) |
| **Templates** | `tab_company.php`, which brings in `colleagues.php` (+ `colleague_roles_help.php`) and, from `views/commerce2customer/tmpl/` with `renderPartOf()`, `company_change.php` (three times, with `$this->changePart` set to `button`, `status`, `dialog`), `timezone_card.php` and `currency_card.php` |
| **Root element** | `div.c2p-columns`: `section.c2p-company-facts.commerce2-partner-company-profile` (`dl.c2p-facts.c2p-facts-<section>`, `dd.commerce2-partner-fact-<field>`), `section.commerce2-company-change-status` (`data-status`), `section.commerce2-partner-conditions`, `section.commerce2-partner-territories`; then `section.commerce2-partner-colleagues` (`table.commerce2-partner-colleagues-table`, `tr.commerce2-partner-colleague-row.is-suspended`), `form.commerce2-timezone-form`, `form#commerce2-currency-form`, and the dialog `div.modal.commerce2-company-change-dialog` > `form#commerce2-company-change-form` |
| **Scripts** | `configbox/commerce2companychange::initCompanyChangeDialog` (Edit company details), `configbox/formmodal::initFormModals` (Change role), `configbox/xhrforms::initXhrForms` |
| **Requests** | All POST to `tab=company` with an `act=`: `change-request`, `change-withdraw` (`requestCompanyChange()`, `withdrawCompanyChange()`); `colleague-invite`, `colleague-role`, `colleague-suspend`, `colleague-reactivate`, `colleague-remove`, `invitation-withdraw` (`runColleagueAct()`); `timezone`, `currency` |
| **Data** | `partner`, `sections`, `fieldsBySection`, `values`, `factValues` (the company's details), `changeRequest`, `changeValues`, `changeFieldsBySection`, `changeSections`, `rates`, `conditions`, `territoriesEnabled`, `territories`, `storeName`, the colleagues (`colleagues`, `roles`, `role`, `isSupervisor`, `openInvitations`, `employeeVisibility`, `editColleague`), `ownTimeZone`, `currencyState`; from the `company` part of `preparePortal()` and `prepareColleagues()`. See [Data](#data-company) |
| **Texts** | `COMMERCE2_PARTNER_*` (facts, conditions, territories), `COMPANY_CHANGE_*` (the dialog and its status), `PARTNER_TEAM_*` and `COMMERCE2_COMPANY_*` (colleagues), `INVITATION_FIELD_*`, `TIMEZONE_CARD_*`, `CURRENCY_CARD_*`, `CURRENCY_PREFERRED_*` |

![The partner Company tab: "The company" (name, website, e-mail, phone, VAT ID, address, contact person) with Edit company details; "Your conditions" (Commission, Share of the overage, Pricing, Ordering, Your customers); "Your sales territories"; "Accounts in this company" (name and e-mail, role badge, last sign-in, quotes and orders, Change role, Suspend, Remove); "Invite a colleague"; "Your time zone"; "Your company's currency".](img/partner-company-1440.webp)

*The partner Company tab · wide screen, 1440 px*

1. **The company** with **Edit company details** (a dialog; nothing changes until the store has
   checked the request, the same dialog as in the [customer area](customer-area.md#company)).
2. **Your conditions**: Commission, Share of the overage, Pricing (for example Automatic pricing),
   Ordering ("You can place orders and accept quotes", or quotes only), Your customers ("Must name
   the customer" or not). "Single products can carry other percentages - each quote shows what
   applies to it."
3. **Your sales territories**, "Assigned by us. Write to us if something should change."
4. **Accounts in this company**: name and e-mail, role (Employee, Supervisor), last sign-in, quotes
   and orders, and for supervisors **Change role**, **Suspend** / **Reactivate**, **Remove**.
5. **Invite a colleague** (supervisors): first and last name, e-mail, role, a few words for the
   e-mail, **Send the invitation**; then "Invitations not accepted yet" with **Withdraw**.
6. **Your time zone** and **Your company's currency**.

**Roles**: Employee and Supervisor. With **Employees see** *own documents* an employee sees only the
quotes and orders they raised, and a note says so; supervisors see all of the company's.

![The Edit company details dialog for a partner: Your company (name, website, e-mail, phone, VAT ID, registration number), Address, Who we talk to, Cancel and Send the request.](img/partner-company-edit-1440.webp)

*The Edit company details dialog for a partner · wide screen, 1440 px*

![The partner Company tab on a phone: blocks stacked; each colleague as a card.](img/partner-company-390.webp)

*The partner Company tab · phone, 390 px wide*

### Interactions

Only a supervisor has the colleague actions and the invitation form; an employee reads "A colleague
needs access, or somebody left? Your company's supervisor looks after the accounts - or ask us."
Nobody has actions on their own row.

| Control | What happens | Feedback | Afterwards | Phone |
|---|---|---|---|---|
| **Edit company details** | Opens the dialog over the tab | The first field takes the focus | See the dialog below | A scrollable dialog with less padding below 560px |
| **Change the request** / **Withdraw** (while a change waits) | Opens the dialog ("Sending another request replaces this one.") / asks "Withdraw your change request?" | Spinner on **Withdraw** | The dialog; or "Your change request was withdrawn." | Same |
| **Change role** | Opens "Role of %s" (Role, **Save**, **Cancel**) in a dialog | The link shows a spinner while the form loads | Saved: "The role was saved."; the dialog closes and the focus lands on the same colleague's **Change role**. The last supervisor stays: "Your company needs at least one supervisor. Make somebody else supervisor first." | The dialog fills the screen below 576px |
| **Suspend** | Asks "Suspend %s? They are signed out and cannot sign in, and their API keys and AI agents stop working - until you reactivate the account. Nothing is deleted." | Spinner | "The account is suspended. They cannot sign in until you reactivate it."; the row shows **Reactivate** | The table scrolls sideways |
| **Reactivate** | Asks "Reactivate %s? They can sign in again, and their API keys and AI agents work again." | Spinner | "The account is active again." | Same |
| **Remove** | Asks "Take %s out of your company?", then "Their %s move to you and stay with the company. They still show who made them." (or "They have no quotes or orders yet.") and "Their API keys and AI agent connections are switched off. Their shop login stays theirs, without access to the partner area." | Spinner | "Your colleague no longer works for the company here.", with "Their %s are yours now." when something moved | Same |
| **Send the invitation** ("Invite a colleague": First name, Last name, Email, Role, "A few words in the e-mail") | Sends the invitation e-mail with a link to [the invitation page](#the-invitation-page) | Spinner and "Saving..."; fields marked | "The invitation went to %s. They join your company as soon as they accept it." (or "The invitation went to %s. Once they accept it, the store checks the request and lets them in." where the store approves colleagues); the invitation is listed under "Invitations not accepted yet" | Full-width button |
| **Withdraw** (an open invitation, "link works until %s") | Asks "Withdraw the invitation to %s? Its link stops working." | Spinner | "The invitation was withdrawn. Its link does not work any more." | Same |
| Time zone select, **Save** | Saves the zone that dates and times in the shop, in e-mails and in documents are shown in | Spinner; "Please choose a time zone from the list." | "Your time zone was saved." | Same |
| Currency select, **Save** (where the person may change it; otherwise the select is greyed with the reason) | Saves the company's currency | Spinner | "The currency was saved." | Same |

**The Edit company details dialog** has Your company, Address, Who we talk to and an optional
"Message to the store". **Send the request** sends it; refusals are marked in the dialog, which stays
open. Sent, the dialog closes, the tab shows "Change requested on %s - waiting for review", and "Your
request was sent. We will let you know by e-mail once it is decided." appears. **Cancel**, the close
button, Esc and a click on the dimmed page close it without sending.

**The Change role dialog** does not close on a click beside it; **Cancel**, the close button and Esc
do, and the focus goes back to **Change role**. Without the area's script the link loads the tab with
the role form on it.

## Agent activity

| | |
|---|---|
| **Address** | `partner-area/activity` (`view=commerce2partner&tab=activity`); one agent only with `agents[]=<connection id>` (from **See what it did**) |
| **Who sees it** | Every signed-in person of an approved sales partner (the tab is always in the row); each sees only what their own agents did |
| **View** | `accountagentactivity` (`ConfigboxViewAccountagentactivity`), put in by `ConfigboxViewAccountagentactivity::getPanelHtml(false)` (without its own heading) in the part `tab_activity.php` |
| **Templates** | `views/accountagentactivity/tmpl/default.php`; the entries are rendered by `ConfigboxAgentLogHelper::renderEntries()`, the Show and Agents menus by `renderShowMenu()` and `renderAgentsMenu()` |
| **Root element** | `div.cb-card.c2p-card.commerce2-partner-agent-activity` > `div.view-accountagentactivity.cb-agentlog-account-view` (the view's own root) > `div.cb-agentlog.cb-agentlog-account` (`data-url-entries`, `data-total`, `data-shown`): `.cb-agentlog-filters` (`.cb-agentlog-filter-<name>`), `.cb-agentlog-chips`, `.cb-agentlog-count`, `.cb-agentlog-entries`, `.cb-agentlog-more-row` |
| **Scripts** | `configbox/agentActivity::initEach`, declared by the activity view's own root; styles `assets/css/agent-activity.css`, coloured for the areas in `commerce2-partner.css` |
| **Requests** | Each filter change and **Show earlier entries**: GET `controller=accountagentactivity&task=entries&output_mode=view_only&format=raw` (`urlEntries`) with the filters `period`, `outcome`, `show`, `agents`, `notable`, and `offset`, `after_day` for the next 50 |
| **Data** | The activity view's own: `rows` and `total` (`ConfigboxAgentLogHelper::findForUser()`, rows of `#__cbx_agent_log` (old name `#__configbox_agent_log`)), `offset`, `filters`, `entriesHtml`, `showMenuHtml`, `agentsMenuHtml`, `connectionChoices`, `outcomeChoices`, `dayFrom`, `dayTo`, `isFiltered`, `ledToText`; from its `prepareTemplateVars()`. See [Data](#data-agent-activity-ai-agents-and-account) |
| **Texts** | `AGENTLOG_*` |

![The partner Agent activity tab with a full list: filters (dates, Show, Notable only, How it ended, Agents), "50 of 115 entries", entries grouped by day with time, a notable mark, what happened ("The customer asked to use AI agents", "Set the prices for the customer on quote …", "Not done - …" in red) and Details.](img/partner-activity-1440.webp)

*The partner Agent activity tab with a full list · wide screen, 1440 px*

The same part as in the [customer area](customer-area.md#agent-activity); this picture shows it
filled: entries grouped by day, notable ones marked, refused ones ("Not done - …") in red with the
reason, and **Agents** as a filter once there is more than one.

### Interactions

Every filter applies as soon as it changes: the list is fetched again in place, without a page load
or a button, and the address stays the same.

| Control | What happens | Feedback | Afterwards | Phone |
|---|---|---|---|---|
| **From - to** (two date fields) | Filters once both days are set | A small spinner ("Loading") beside the count | The entries of those days | Full width |
| **Show** | A checkbox menu of the kinds of action, with **Select all** and **Only what changed something** | The button names the choice ("Everything", "Everything except %s", "3 of 5 kinds") | Each tick reloads the list; Esc or a click elsewhere closes the menu | Full width |
| **Notable only** | Only orders, quotes, approvals, deletions and what was refused, failed or waits | Spinner | The shorter list | Same |
| **How it ended** | Any, Refused or failed, Done, Waiting for approval, Refused, Failed | Spinner | The list | Full width |
| **Agents** (more than one agent) | A checkbox menu of the agents | "All agents", "2 of 3 agents" | As **Show** | Full width |
| **Clear filters** (only while filtered) | Sets every filter back | Spinner | The whole list | Same |
| **Details** | Unfolds the entry's facts in place, such as When, Kind of entry, How it ended and Took | `aria-expanded` | Pressed again, it folds | Same |
| "Led to quote %s", "Led to order %s" | Loads the document | Normal link | [The quote](quote-and-order.md#the-quote) or [the order](quote-and-order.md#the-order) | Same |
| **Show earlier entries** | Adds the next 50 | Spinner; "50 of 83 entries" | The longer list | Full-width button |

**Show**, **Notable only** and **Agents** are kept for the rest of the visit. A list that cannot be
fetched shows "The entries could not be loaded. Please try again."; filters that leave nothing show
"Nothing matches these filters." The part is the same as the customer area's
[Agent activity](customer-area.md#agent-activity), which lists every filter choice.

## AI agents

| | |
|---|---|
| **Address** | `partner-area/ai-agents` (`view=commerce2partner&tab=agents`); its sections by `#<id>` |
| **Who sees it** | Every person of an approved sales partner, where the store lets customers connect AI assistants (`ConfigboxAgentAccess::isSwitchedOn()`); what it shows follows the account's agent state |
| **View** | `agentaccess` (`ConfigboxViewAgentaccess`), with `embedded` set, rendered by the part `tab_agents.php` (`renderView('content')` of the agent view) |
| **Templates** | `views/agentaccess/tmpl/content.php`, which brings in `systems.php` (purchasing and ERP systems) and `webhooks.php` with `renderView()`, so each can be overridden alone in `data/customization/templates/agentaccess/`; its page of its own (`default.php`) is not used here |
| **Root element** | `div.c2p-agents.agent-access.agent-access-state-<state>.kenedo-embedded-view` (`data-state`; states `off`, `enabled`, `blocked`, `not_allowed`, `request`, `pending`, `rejected`) inside the partner root; as an embedded view it carries the agent view's own `data-view-id` and `data-init-calls-*` (`KenedoView::getEmbeddedViewAttributes()`) |
| **Scripts** | The agent view's own `configbox/xhrforms::initXhrForms`, `configbox/formissues::initEach` and `configbox/storefrontarea::initSectionLinksEach` (the jump cards), declared by its root, plus inline scripts in `content.php` and `systems.php` (folding panels, key presets, copy) |
| **Requests** | `controller=agentaccess`, tasks `request`, `rename`, `savePermission`, `saveLimits`, `turnOff`, `issueKey`, `revokeKey`, `createWebhook`, `pauseWebhook`, `resumeWebhook`, `deleteWebhook`, `testWebhook`; systems `controller=machineaccess` (`request`, `settings`, `secret`, `revoke`, `signin`, `check`) |
| **Data** | The agent view's own: `state`, `reason`, `connections` (`ConfigboxAgentAccess::getConnections()`), `limitsRefusal`, `mcpUrl`, `apiKeys` (`ConfigboxCustomerApiKeys::getKeysFor()`), `webhooks` (`ConfigboxCustomerWebhooks::getFor()`, each with `log`), `isPartner`, `mayOrder` and the `url…` targets; `systems.php` reads `ConfigboxMachineAccess` itself. See [Data](#data-agent-activity-ai-agents-and-account) |
| **Texts** | `AGENT_*` (page, guide, request, limits), `API_KEY_*`, `CWH_*` (webhooks), `MACHINE_ACCESS_*` (systems), `OAUTH_ORDER_*` |

![The partner AI agents tab with connected agents: the notice "Your account can use AI agents", the four jump cards, "Your connected agents" with Connect another agent and What they did; per agent its name, permission badge, connected and last used dates, "Give this agent a name", See what it did, Turn off, What it may do (four levels as cards), and "What it may order by itself" (limits) with Save limits.](img/partner-ai-agents-1440.webp)

*The partner AI agents tab with connected agents · wide screen, 1440 px*

The same long page as in the [customer area](customer-area.md#ai-agents): the state, jump cards,
how to connect an agent, the connected agents, systems, API keys and webhooks. With agents connected, **Your connected
agents** lists each one: its name (or "Give this agent a name"), the permission badge, "Connected" and
"Last used", **See what it did**, **Turn off** (a turned-off agent shows "Turned off" and **Rename**),
**What it may do** as four choice cards, and **What it may order by itself** with two limits.

### Interactions

The tab is one long page; its forms work like every form in the area, and the forms for a new
system, key or webhook are folded panels that open in place. The full list of its controls and
messages is in the customer area's [AI agents](customer-area.md#ai-agents); they are the same here.

| Control | What happens | Feedback | Afterwards | Phone |
|---|---|---|---|---|
| A jump card | Scrolls to that section and opens it if folded | – | The section | Cards stack |
| **Copy** (the address, the text for the agent) | Copies it | Reads "Copied" for two seconds | – | Same |
| **Connect another agent** | Scrolls to "Connect another agent" | – | The address to copy | Same |
| **What they did**, **See what it did** | Loads Agent activity, for every agent or only this one | Normal link | [Agent activity](#agent-activity) | Same |
| **Rename**, **Save name** | Gives the agent a name | Spinner | "Saved - the agent has its new name, in its activity too." | Same |
| **Turn off** | Ends the connection at once; no question asked | Spinner | "That assistant can no longer use your account."; "Turned off" | Same |
| "What it may do", **Save** | Saves the level | Spinner | "Saved - the agent may do that from its next step on." | Same |
| **Save limits** | Saves the largest single order and the total per calendar month | Spinner; amounts checked | "Saved. An order above a limit waits in your account until you have approved it yourself." | Fields stack |
| **New API key**, **Create key**, **Revoke** | Unfold the form, make a key (shown once), stop a key without asking | Spinner | "Your API key is ready. Copy it now - it is not shown again." / "The key no longer works." | Same |
| **New webhook**, **Create webhook**, **Send test event**, **Pause**, **Switch on again**, **Delete** | Set up, test, hold, resume and delete a webhook; **Delete** asks "Delete this webhook? Nothing more is sent to it, and its delivery log goes too." | Spinner | The webhook's messages, for example "The webhook is deleted. Nothing more is sent to it." | Same |
| **Set up a system**, **End access**, **Check the setup** | A purchasing or ERP system's access; **End access** asks "End the access of %s? The system cannot sign in any more." | Spinner, "Checking..." | "The access of %s has ended. The system cannot sign in any more." | Same |

## Account

| | |
|---|---|
| **Address** | `partner-area/security` (`view=commerce2partner&tab=security`); `&prompt=1` with "Protect your account", `&return=<base64url>` where **Continue** goes |
| **Who sees it** | Every person of an approved sales partner, where the platform offers account security (`ConfigboxAccountSecurity::isAvailable()`) |
| **View** | `accountsecurity` (`ConfigboxViewAccountsecurity`), with `embedded` set, rendered by the part `tab_security.php` (`renderView('content')` of the security view) |
| **Templates** | `views/accountsecurity/tmpl/content.php`; its page of its own (`default.php`) is not used here |
| **Root element** | `div.cb-account-security.kenedo-embedded-view` inside the partner root, with the security view's own init attributes; the prompt `section.cb-account-security-prompt.cb-account-security-prompt--<mode>` (`#account-security-prompt`) |
| **Scripts** | `configbox/accountSecurity::initSection`, declared by the content's root (and loaded by the partner view as well) |
| **Requests** | `controller=accountsecurity`, tasks `startAuthenticator`, `confirmAuthenticator`, `createBackupCodes`, `removeFactor`, `getPasskeyOptions`, `addPasskey`, `renamePasskey`, `dismissPrompt`, `changePassword` |
| **Data** | The security view's own: `factors` (`ConfigboxAccountSecurity::getFactors()`) split into `apps`, `passkeys`, `backupCodes`, `otherFactors`; `supportsSecondFactor`, `supportsPasskeys`, `policy`, `promptMode`, `showPrompt`, `setupRequested`, `urlContinue`, `formToken`. See [Data](#data-agent-activity-ai-agents-and-account) |
| **Texts** | `ACCOUNT_SECURITY_*`, `LOGIN_PASSKEY_*` |

![The partner Account tab: Password only, Authenticator app, Backup codes, Passkeys and Password, and at the end "Signed in as" with Log out, as in the customer area.](img/partner-account-1440.webp)

*The partner Account tab · wide screen, 1440 px*

Password, authenticator app, backup codes and passkeys of the signed-in person, the same part as in
the [customer area](customer-area.md#account). When the store requires a second step for partner
people, every other tab leads here until it is set up.

### Interactions

The tab has its own script: results show in a notice above the cards, and after most changes the
page loads again. The customer area's [Account](customer-area.md#account) has the full list of
messages.

| Control | What happens | Feedback | Afterwards | Phone |
|---|---|---|---|---|
| **Not now** (optional prompt only) | Puts "Protect your account" aside | "One moment..." | The page the person was on, or the partner area | Same |
| **Set up an authenticator app**, **Turn on**, **Cancel** | QR code and key, then the six-digit code | "Checking..."; "That code is not right. Check that the time on your phone is correct and enter the code that is shown now." | The first app: the backup codes, shown once, with **Copy codes** and **I have saved them** | Same |
| **Make new backup codes** | Asks "Make new backup codes? Your current backup codes stop working." | "One moment..." | The new codes, shown once | Same |
| **Remove** (app or passkey) | Asks "Remove this? You can no longer use it to sign in." | "One moment..." | The page loads again | Same |
| **Rename** (passkey) | The browser's prompt "New name for this passkey" | – | The new name in place | Same |
| **Add a passkey** | The browser or phone makes a passkey | "Waiting for your passkey..." | The page loads again; "The passkey was not used. You can try again." when cancelled | Same |
| **Change password** | Checks the current password, saves the new one | "One moment..."; "Your current password is not right." | "Your password is changed."; no page load | Same |
| **Continue** (after "Your account is protected") | Leaves for where the person was going, or the partner area | Normal link | That page | Same |

**When the store requires a second step**, the partner area sends every other tab here
(`tab=security&prompt=1`), without **Not now**, until an app or a passkey is set up.

## The invitation page

| | |
|---|---|
| **Address** | `invitation` with the link's token (`view=invitation&token=<token>`), as the e-mail has it |
| **Who sees it** | Whoever opens an invitation link: a colleague a supervisor invited, or somebody a company administrator or the store invited |
| **View** | `invitation` (`ConfigboxViewInvitation`); `ConfigboxControllerInvitation::display()` decides the state and hands it the invitation |
| **Templates** | `views/invitation/tmpl/default.php` |
| **Root element** | `div.cb-content.kenedo-view.view-invitation.commerce2-partner-view.cb-invitation-view.cb-invitation-state-<state>` (`welcome`, `join`, `done`, `dead`, `busy`): `header.c2p-hero.cb-invitation-head`, `form.cb-card.c2p-card.c2p-form.cb-invitation-form` with `dl.cb-invitation-facts`, `.cb-invitation-failure`, `.cb-invitation-submit` |
| **Scripts** | `configbox/invitation::initEach` (the live password rules, Show what I type, the busy button), `configbox/formissues::initEach` |
| **Requests** | The form posts back to its own address (`urlForm`, the token in it); **Sign in** leads to `urlSignInHere` or `urlLogin`, **Choose my password** to `urlReset` |
| **Data** | `state`, `outcome`, `invitation`, `purpose`, `rules`, `errors`, `failure`, `hostSetsPassword`, `signedInAsInvitee`, `storeName`, `storeEmail` and the `url…` targets. See [Data](#data-the-invitation-page) |
| **Texts** | `INVITATION_*` (`INVITATION_PAGE_*`, `INVITATION_JOIN_*`, `INVITATION_DONE_*`, `INVITATION_DEAD_*`, `INVITATION_BUSY_*`), `TIMEZONE_FIELD_*` |

A colleague invited by a partner (or a company administrator) opens `invitation`, at most 640px
wide:

| State | Content |
|---|---|
| welcome | "Welcome to %s", what the invitation is for, name, "You sign in with", company; "Choose your password" with a live checklist ("At least %s characters", "Not your e-mail address", "Both fields hold the same password"), "Show what I type", **Set password and sign in** (busy "Setting up your account…") |
| join | **Join the company** (busy "Joining…") or **Sign in**; "You are signed in with another account. Sign out, then sign in with the address this invitation went to." |
| done | "Your account is set up" or "You are in" |
| dead | "This invitation link does not work any more", a mail link to the store, and a note for those who set their password already |
| welcome, when the website sets the password | The same facts, "Confirm, and we set up your account. You then get a second e-mail with a link to choose your password." and **Set up my account** |
| done, three outcomes | "Your account is set up" with "We sent a second e-mail to %s…"; "Your account is set up" with **Choose my password**; or "You are in" with **Sign in** |
| busy | "Please wait a moment": the page was opened very often in a short time |

### Interactions

The invitation page is a plain form: sending it loads the next page. Its script only adds the live
password rules, **Show what I type** and the busy state.

| Control | What happens | Feedback | Afterwards | Phone |
|---|---|---|---|---|
| **Password**, **The same password again** | Typing ticks the rules live ("At least %s characters", "Not your e-mail address", "Both fields hold the same password") | Each rule turns met or failed as typed (`data-state` open, met, failed) | – | Full width |
| **Show what I type** | Shows both passwords as plain text, or hides them again | – | – | Same |
| **Set password and sign in** | Sets the password, the time zone, and signs the person in | Busy "Setting up your account…"; a second press is ignored | Signed in, on the partner area (for a sales partner's colleague) with "Welcome, %s. Your password is set and you are signed in."; refused: the page again with the failed rules marked | Full-width button |
| **Set up my account** (the website sets the password) | Sets up the account | Busy "Setting up your account…" | "Your account is set up", and a second e-mail with the password link | Same |
| **Join the company** (signed in with the invited address) | Adds the existing account to the company | Busy "Joining…" | The partner area with "Welcome to %s. You sign in for the company from now on.", or, where the store approves colleagues, "Thank you. The store checks the request and lets you know by e-mail." | Same |
| **Sign in** (an account exists for the address) | Loads sign-in and comes back to this page | Normal link | [Sign-in](classic-quotes-and-account.md#sign-in), then **Join the company** | Same |
| **Choose my password** | Loads the website's page that sends a password link | Normal link | The website's password reset | Same |
| **Sign in** (done, "You are in") | Loads sign-in, then the partner area | Normal link | [Sign-in](classic-quotes-and-account.md#sign-in) | Same |
| The store's e-mail address (dead link) | Opens the mail program | – | – | Same |

Signed in with another account, **Join the company** is refused with "You are signed in with another
account. Sign out, then sign in with the address this invitation went to." An invitation into a
direct customer's company leads to the Company tab of the [customer area](customer-area.md#company)
instead of the partner area.

## How it connects

| Direction | Screen | When |
|---|---|---|
| From | [Sign-in](classic-quotes-and-account.md#sign-in) | After signing in, for partner people the first area; the account page links it as "Partner area" |
| From | **Become a sales partner** on [sign-in](classic-quotes-and-account.md#sign-in) and the website's links | Opens the application page (`commerce2partnerrequest`) |
| From | [The quote](quote-and-order.md#the-quote), **Back**; [the order](quote-and-order.md#the-order), "To your orders" | The page of the area the document was opened from |
| From | [The invitation page](#the-invitation-page) | After setting the password or joining |
| From | E-mails to the partner with the area's address (`{portal_url}`), and the answer to a change of company details | "Your company details are on the Company tab of your partner area:" |
| From | [Customer area](customer-area.md) and its company request page | A person who works for a sales partner is sent on to this area |
| To | [The quote](quote-and-order.md#the-quote) | A quote number, **View**, "Led to quote %s" |
| To | [The order](quote-and-order.md#the-order) | An order number, **View**, "Led to order %s" |
| To | The quote PDF (new browser tab) | **PDF** |
| To | [Product list](product-list.md), then the [configurator](configurator.md) | **Configure a product** |
| To | [Sign-in](classic-quotes-and-account.md#sign-in) | A guest opening the area, or a session that ended; **Sign in** on the application and invitation pages |
| To | [Not available](more-commerce-pages.md#not-available) | Sales partners are off, or Commerce is off |
| To | The store's home page | **Log out** |

<!-- FLOWS: generated by docs/internal/tools/storefront_flows.py -->
**In these flows:** [Prices: shown, on request or hidden](flows.md#prices-shown-on-request-or-hidden) · [Becoming a sales partner](flows.md#becoming-a-sales-partner) · [Quoting and ordering for a partner's customer](flows.md#quoting-and-ordering-for-a-partners-customer) · [Accounts: classic and Commerce](flows.md#accounts-classic-and-commerce)
<!-- /FLOWS -->

## States and messages

| State | What the partner sees |
|---|---|
| No quotes (Overview) | "No quotes yet. Configure a product, put it in the cart and choose the customer it is for." |
| Empty lists | "No quotes to show." / "No orders to show." |
| No customers | "You have no customers yet. Add the first one below." / "No customer matches these filters." |
| No territories | "No sales territories assigned yet - ask %s." |
| Two-factor required | Every tab leads to Account until it is set up |

## Phone and tablet

- From 768px to 899px the area's title is smaller, so that the company name beside it fits.
- Below 768px the head folds into the tab button: **Log out** is the last entry of its list, **Configure a
  product** leads the Overview, the title stays for a screen reader. An override of `portal_head.php` without
  `.c2p-portal-head-folds` keeps the head.

As in the [customer area](customer-area.md#phone-and-tablet): the tab row becomes one button, tiles
go two per row, lists become cards, and below 576px the filter bars of Quotes, Orders and Customers fold
behind one **Filter** button and **Show more** is full width. The colleagues tables do not become cards;
they scroll sideways.
The customer and **Change role** dialogs fill the screen below 576px; **Edit company details** stays a
scrollable dialog, with less padding below 560px.

## Data

What the templates have to show, where it comes from, and its shape. Every template of the area reads
from `$this`, the view object. For the frame, the states before the area and the first five tabs that
is `ConfigboxViewCommerce2Partner` (`src/Customer/Views/Commerce2PartnerView.php`): it declares each property,
most with a doc comment, so that file is the list of what a template can use. `prepareTemplateVars()`
fills them: `prepareApplication()` before the area, `preparePortal()` once the partner is approved, and
of that only the part for the tab asked for (`if ($this->tab === ...)`), with `prepareColleagues()` on
the Company tab. The Agent activity, AI agents and Account tabs have the `$this` of their own view; the
invitation page too. Each tab's block names its data; the tables below give the shapes.

| On `$this` | What it holds | Comes from | Shape |
|---|---|---|---|
| `state` | Where the person stands: `signed_out`, `visitor`, `none`, `pending`, `rejected`, `suspended`, `approved` | `ConfigboxCommerce2Partner::getStateForParty()`; `visitor` on the application page | String |
| `tab`, `tabs`, `tabUrls` | The tab shown, and the tab row: Agent activity always, AI agents and Account where they are switched on | `preparePortal()`; `ConfigboxAgentAccess::isSwitchedOn()`, `ConfigboxAccountSecurity::isAvailable()` | String; arrays tab key => label, tab key => URL |
| `partner` | The sales partner company: name, status, `may_place_orders`, `decision_note`, its profile fields | `ConfigboxCommerce2Partner::getPartnerForParty()` | A `#__cbx_company` row (`SELECT sp.*`), the table of the `ConfigboxModelCompany` KenedoModel; columns as `generated/records/read/company.php` lists them |
| `partyId`, `employee` | The signed-in person's party, 0 until their first action here (the page only reads); their request or standing in the company | `ConfigboxCommerce2Party::getCurrentPartyId()`, `ConfigboxCommerce2Partner::getEmployee()` | Int; a `#__cbx_company_user` row plus `display_name`, `email`, `partner_name`, `partner_code` and `info` (what they told about their company, field => value), built by `PartnerEmployees::load()` (`src/Customer/Partners/`); no generated shape |
| `rates`, `earnings`, `seesAllDocuments` | The company's general percentages; what its orders earned (an employee who sees only their own: their orders); whether the person sees every document of the company | `Commerce2CommissionService::resolveRates()`, `Commerce2CommissionService::getPartnerTotals()`, `ConfigboxCommerce2PartnerTeam::seesAllDocuments()`; set on every tab | Arrays: `commissionPercent`, `overagePercent` (floats), `commissionSource`, `overageSource`; `orders` (int), `orderNet`, `commission`, `overage`, `deducted` (after refunds), `total` (less `deducted`; decimal strings, in the base currency); boolean |
| `filters`, `quoteStatusLabels`, `orderStatusLabels`, `dealStatusLabels`, `dealStageTitles` | The filters in effect on Quotes and Orders (`customer`, `status`, `q`, `stage`, `deal`), and the choices of the status and deal filters and columns | `preparePortal()`; `ConfigboxStorefrontCommerceHelper::getQuoteStatusFilter()`, `ConfigboxCommerceEnums::orderStatus()`, `Commerce2DealService::statusLabels()`, `Commerce2DealService::getStages()`; set on every tab | Arrays; labels keyed by status, stage titles by stage id (the `ConfigboxModelDealstages` records, `generated/records/read/deal-stage.php`) |
| `currency`, `urlProducts`, `urlArea`, `urlApply`, `urlCart`, `urlLogin`, `urlSaveTimeZone`, `urlSaveCurrency`, `urlSaveCustomer`, `pageLink`, `visitorMayApply` | The store's base currency code, **Configure a product** (empty: no button), the area's addresses and form targets; the application page's own link and switch | settings, `ConfigboxCommerce2Partner::getProductListUrl()`, `KLink::getRoute()`, `ConfigboxControllerCommerce2partnerrequest` | Strings, a boolean |
| `dialogQuotes`, `dialogQuotesCut`, `dialogAsksCustomer`, `dialogAsksReference`, `dialogHasCustomers`, `dialogCustomerSelectHtml`, `dialogShowsPrices` | Not this page: the configurator's "Add to a quote" dialog (template `quotedialog`) | `prepareQuoteDialog()`; `Commerce2QuoteService::getQuotesOpenForLines()`, `ConfigboxCustomerSelectHelper::getSelectHtml()` | Objects (`id`, `quote_number`, `status`, `customer_party_id`, `customer_undisclosed`, `customer_name`, `total_net`, `line_count`, `created_at`), booleans, HTML |

The area reads its records with queries of its own, not through the models' `getRecord()` or
`getRecords()`: quotes, orders, customers and the company arrive as plain database rows, without the
hydration and casting of [KenedoModel](../../technical/com_configbox_kenedo_model.md) records. Their
tables are those of property-driven models all the same, so the generated shapes list the columns:
`ConfigboxModelQuote` (`generated/records/read/quote.php`), `ConfigboxModelSalesOrder`
(`sales-order.php`), `ConfigboxModelParty` (`party.php`) and `ConfigboxModelCompany` (`company.php`),
with the API schemas in `generated/schemas/read/` (see
[Type generation](../../technical/com_configbox_type_generation.md)). The company's fields are
model-driven on this page: the application form and "The company" on the Company tab loop over the
`ConfigboxModelCompany` properties that carry an `applicationField` entry, read with `getProperties()`,
so a field a store adds through `model_property_customization/` with such an entry (and the column a
migration gives it) shows on both, and in the Edit company details dialog. As the queries read `d.*` and
`sp.*`, such a column is in the quote, order and company rows too; once the store re-runs
`configbox:generate-types`, its generated shapes list it. The same data as a customer's AI agent reads it:
[`cbx_shop_list_quotes`](../../technical/reference/storefront-mcp/cbx_shop_list_quotes.md),
[`cbx_shop_list_orders`](../../technical/reference/storefront-mcp/cbx_shop_list_orders.md),
[`cbx_shop_list_customers`](../../technical/reference/storefront-mcp/cbx_shop_list_customers.md),
[`cbx_shop_get_company_details`](../../technical/reference/storefront-mcp/cbx_shop_get_company_details.md);
the application as an agent sends it:
[`cbx_shop_apply_as_sales_partner`](../../technical/reference/storefront-mcp/cbx_shop_apply_as_sales_partner.md).
As the Commerce API and webhooks give it: [quote](../../technical/reference/webhooks/payload-quote.md),
[order](../../technical/reference/webhooks/payload-order.md),
[company](../../technical/reference/webhooks/payload-company.md),
[account request](../../technical/reference/webhooks/payload-account-request.md),
[invitation](../../technical/reference/webhooks/payload-invitation.md).

To give a template more to show, override the view class or the model as
[Controllers & models](../com_configbox_overriding_controllers_and_models.md) describes, and read the
added value from `$this` in your template override.

### Data: States before the area

| On `$this` | What it holds | Comes from | Shape |
|---|---|---|---|
| `sections`, `fieldsBySection` | The form's sections (Your company, Address, Who we talk to) and the fields the store asks for in each | `ConfigboxCommerce2Partner::getApplicationSections()`, `ConfigboxCommerce2Partner::getApplicationFields(true)` | Section key => heading; section key => arrays with `name`, `label`, `formLabel`, `section`, `input`, `width`, `mode` (`required`, `optional`), `default`, `locked` |
| `values`, `countries`, `fieldErrors` | What the fields start with (what was just refused, else what a declined request said), the country choices, what was wrong per field | `prepareApplication()`, the session, `ConfigboxCountryHelper::getCountries()` | Field name => string; ISO code => name; field name => message |
| `accountValues`, `isRequestPage` | On the application page: what the visitor typed for their account (never the password); whether the form came from there | `prepareTemplateVars()` | `account_first_name`, `account_last_name`, `account_email`, `timezone`; boolean |
| `employee`, `partner` | The pending or declined request (its `display_name`, `company_name`, `decision_note`); the paused company's `decision_note` | as in the frame | as in the frame |

### Data: Overview, quotes and orders

| On `$this` | What it holds | Comes from | Shape |
|---|---|---|---|
| `stats` | Overview: `openQuotes`, `waitingQuotes`, `orders`, `customers` | counts in the `overview` part of `preparePortal()` | Array of ints |
| `quotes` | The latest five (Overview), or the newest 25 filtered and as many more as **Show more** asked for (Quotes), newest first, as far as the person may see them | `loadQuotes()` with `Commerce2QuoteService::visibilityCondition()`, `filterSql()`, `dealFilterSql()` | `#__cbx_quote` rows plus `customer_name` and `prices_released` (`Commerce2QuoteService::pricesAreReleased()`); the template reads `quote_number`, `customer_reference`, `customer_undisclosed`, `status`, `deal_status`, `deal_stage_id`, `deal_expected_close_date`, `total_net`, `commission_total`, `overage_total` |
| `quoteUrls`, `quotePdfUrls` | Each quote's page and PDF | `ConfigboxCommerce2Partner::getDocumentLink()` | Quote id => URL |
| `orders`, `orderUrls` | The newest 25 orders, filtered, and as many more as **Show more** asked for | the `orders` part of `preparePortal()` | `#__cbx_order` rows plus `customer_name`; order id => URL |
| `paging` | Quotes and Orders: how many there are, how many show, where **Show more** leads (`''` once all show) | `ConfigboxStorefrontCommerceHelper::getShowCount()`, `makePaging()`, `getListUrl()` | `total`, `shown` (ints), `urlMore` (string); `commerce2customer/tmpl/list_paging.php` reads it |
| `filterBar` | The filter bar `list_filters.php` prints; set by the tab right before | `getDocumentFilterBar($tab)`, `getCustomerFilterBar()` | `tab`; `search` (`value`, `hint`); `selects` (`name`, `label`, `options` value => text, `selected`) |
| `hostOrderRefs`, `hostCharges` | For orders a host shop (Magento) placed: its number, what it charges with shipping and tax | `ConfigboxStorefrontCommerceHelper::hostOrderRefsOf()`, `hostOrderCharges()` | Order id => string; order id => array with `grandTotal` |
| `deductionsByOrder` | What refunds of the orders took back from the commission, in the cell **You earn** (setting **Deduct commission after a refund**) | `Rovexo\CbxCore\Sales\Commission\DeductionList::getOfOrders()` | Order id => list of arrays: `date`, `commission`, `overage`, `total`, `currency` |
| `customers` | Quotes and Orders: the choices of the Customer filter | `ConfigboxCommerce2Party::listCustomersForAgent()` | `#__cbx_party` rows, see Customers |
| `currencyTile`, `urlCurrencyCard` | Overview: the Preferred currency tile, and where it leads | `ConfigboxDocumentCurrency::getTileState()` | `code`, `name`, `isDefault`, `canEdit`, `forCompany`; `null` where the store has one currency |

### Data: Customers

| On `$this` | What it holds | Comes from | Shape |
|---|---|---|---|
| `customers`, `listedCustomers` | Every customer of the company and the person; those the filters let through | `ConfigboxCommerce2Party::listCustomersForAgent()`, `customerMatchesFilters()` | `#__cbx_party` rows with the columns of `ConfigboxCommerce2Party::CUSTOMER_COLUMNS` (`id`, `kind`, `display_name`, `first_name`, `last_name`, `email`, `phone`, `tax_id`, `is_anonymous`, `preferred_currency_id`, the default address ids), plus `quote_count`, `order_count`, `open_quote_count`, `open_order_count` |
| `customerAddresses`, `editAddress` | Each customer's addresses; the first one of the customer in the form | `ConfigboxStorefrontCommerceHelper::projectAddresses()` | Customer id => arrays with `addressId`, `label`, `recipientName`, `organization`, `line1`, `line2`, `postalCode`, `city`, `countryCode`, `phone`, `isDefaultBilling`, `isDefaultShipping` |
| `customerFilters`, `customerCountries` | The filters in effect (`q`, `type`, `activity`, `country`); the countries the customers have addresses in | `preparePortal()`, `ConfigboxCountryHelper::getLocalizedName()` | Array of strings; ISO code => name, by name |
| `editCustomer`, `showCustomerForm`, `customerFieldModes`, `customerAddress` | The customer in the form; whether the page opens at the form; which fields show and which are needed; the form's country, state, county and city selects | `preparePortal()`, `ConfigboxStorefrontCommerceHelper::getAccountFieldModes()`, `getAddressFormPlace()` | A row of `customers`; boolean; field => `hidden`, `optional`, `required`; array (`countryId`, `stateId`, `countyId`, `cityId`, `hasStates`, ...) |
| `editUrls`, `customerQuoteUrls`, `customerOrderUrls`, `urlAddCustomer` | Edit, the counts' links into Quotes and Orders, **Add a customer** | `KLink::getRoute()` | Customer id => URL; string |
| `customerField` | The account field `customer_field.php` prints; set by `tab_customers.php` before each | `tab_customers.php`, with the mode from `customerFieldModes` | `name`, `label`, `type`, `value`, `mode`, `autocomplete` |

The customers are `#__cbx_party` rows, the table of `ConfigboxModelParty`
(`generated/records/read/party.php`); the list selects the columns named in `CUSTOMER_COLUMNS`. To show a
field a store added to the party model, override the view class and load it there.

### Data: Company

| On `$this` | What it holds | Comes from | Shape |
|---|---|---|---|
| `sections`, `fieldsBySection`, `values`, `factValues` | "The company": the profile fields that have a value, by section; their values; how a currency or a country reads | `ConfigboxCommerce2Partner::getApplicationFields(false)` over `partner` | As in the application; field => string |
| `changeRequest`, `changeValues`, `changeFieldsBySection`, `changeSections`, `mayRequestChange`, `urlRequestChange`, `urlWithdrawChange` | The newest change request and what became of it; what the Edit company details dialog starts with and asks | `ConfigboxCommerce2CompanyChange::getLatest()`, `project()`, `getCurrentValues()`, `getFields()` | Array (or `null`) with the request's status and its changes (`field`, `label`, ...); field => string; fields by section |
| `rates`, `conditions` | Your conditions: the two percentages, then Pricing, Ordering, Your customers | `preparePortal()`; `Commerce2QuoteService::resolvePricingMode()`, `ConfigboxCommerceEnums`, `ConfigboxCommerce2Partner::getCustomerDisclosure()` | As in the frame; label => text |
| `territoriesEnabled`, `territories`, `storeName` | Your sales territories, as the partner reads them | `ConfigboxCommerce2Territory::isEnabled()`, `getPlaceNames()` | Boolean; strings ("Bayern, Deutschland"); string |
| `colleagues` | Accounts in this company | `ConfigboxCommerce2PartnerTeam::getColleagues()` | Objects: `party_id`, `display_name`, `email`, `relation_id`, `role` (`employee`, `supervisor`), `suspended_at`, `last_sign_in`, `quotes`, `orders`, `cb_user_id` |
| `role`, `isSupervisor`, `roles`, `employeeVisibility` | The person's role, whether the colleague tools are theirs, the role labels, what employees see (`own`, `all`) | `ConfigboxCommerce2PartnerTeam` | Strings, boolean, role => label |
| `openInvitations`, `editColleague`, `showInviteForm`, `colleagueEditUrls`, `colleagueRemoveConfirms`, `urlColleague…`, `urlInviteColleague`, `urlInvitationWithdraw` | Supervisors only: invitations not accepted yet, the colleague in the role form, the invite form, the links and Remove's question | `prepareColleagues()`; `ConfigboxCommerce2PartnerTeam::getOpenInvitations()`, `describeRemoval()` | Invitation rows (see the invitation page); a row of `colleagues`; boolean; party id => URL or text |
| `ownTimeZone`, `currencyState` | Your time zone (empty: decided by the address); Your company's currency | `ConfigboxUserHelper::getUser()`, `ConfigboxDocumentCurrency::getPreferenceState()` | String; `target` (`company`, `account`), `canEdit`, `currentId`, `companyName` |

`preparePortal()` also sets `people` (`ConfigboxCommerce2Partner::getPeople()`) on this tab; the stock
templates show `colleagues` instead.

### Data: Agent activity, AI agents and Account

Each of these tabs is another view, prepared by its own `prepareTemplateVars()`: its template's `$this`
is that view, not the partner view.

| View | On `$this` | What it holds | Comes from | Shape |
|---|---|---|---|---|
| `ConfigboxViewAccountagentactivity` | `rows`, `total`, `offset` | What the person's own agents did, 50 at a time | `ConfigboxAgentLogHelper::findForUser()` | Rows of `#__cbx_agent_log`; ints |
| `ConfigboxViewAccountagentactivity` | `filters`, `dayFrom`, `dayTo`, `isFiltered`, `outcomeChoices`, `connectionChoices`, `ledToText` | The filters in effect and their choices | `ConfigboxAgentLogHelper::resolveChoices()`, `cleanFilters()`, `getConnections()` | Arrays; connection key => name |
| `ConfigboxViewAccountagentactivity` | `entriesHtml`, `showMenuHtml`, `agentsMenuHtml`, `urlEntries` | The entries and the two menus, ready rendered; the address of the next ones | `ConfigboxAgentLogHelper::renderEntries()`, `renderShowMenu()`, `renderAgentsMenu()` | HTML; string |
| `ConfigboxViewAgentaccess` | `state`, `reason`, `request`, `kind`, `onRequest`, `isPartner`, `mayOrder`, `hasOrders`, `storeHolds` | Where the account stands with AI agents, and why | `ConfigboxAgentAccess::getState()`, `getReason()`, `getLatestRequest()`, `resolve()` | Strings, booleans; the request a row |
| `ConfigboxViewAgentaccess` | `connections`, `limitsRefusal` | The connected agents with their limits | `ConfigboxAgentAccess::getConnections()` | Objects with `name`, `app_name`, `connection_id`, `limit_order`, `limit_month`, `store_limit`, `may_order` |
| `ConfigboxViewAgentaccess` | `apiKeys`, `apiKeyPresets`, `apiKeyHolders`, `apiKeyIssued` | The person's API keys; the key just made, shown once | `ConfigboxCustomerApiKeys::getKeysFor()` | Objects with `id`, `name`, `level`, `created`, `expires`, `last_used`, `revoked`, `holder_name`, `is_own`, `is_active`, ... |
| `ConfigboxViewAgentaccess` | `webhooks`, `webhookEvents`, `webhookCreated`, `webhookTest` | The person's webhooks with their delivery log | `ConfigboxCustomerWebhooks::getFor()`, `getLog()` | Selected columns of `#__cbx_webhooks` (old name `#__configbox_webhooks`) (the `ConfigboxModelWebhooks` table, `generated/records/read/webhook.php`), each with `log` |
| `ConfigboxViewAccountsecurity` | `factors`, `apps`, `passkeys`, `backupCodes`, `otherFactors` | The person's sign-in factors | `ConfigboxAccountSecurity::getFactors()` | Arrays as the platform gives them, `kind` `authenticator`, `backup_codes`, `passkey` or `other` |
| `ConfigboxViewAccountsecurity` | `policy`, `promptMode`, `showPrompt`, `setupRequested`, `supportsSecondFactor`, `supportsPasskeys`, `urlContinue`, `returnEncoded`, `formToken` | What the store requires and what the platform can do | `ConfigboxAccountSecurity::getPolicyFor()`, `getPromptMode()`, `getState()` | Strings, booleans |

The systems part of AI agents (`systems.php`) reads `ConfigboxMachineAccess` directly, not `$this`.

### Data: The invitation page

| On `$this` | What it holds | Comes from | Shape |
|---|---|---|---|
| `state`, `outcome` | `welcome`, `join`, `done`, `dead`, `busy`; after `done`: `host_mail`, `reset_needed`, `existing_account` | `ConfigboxControllerInvitation` | Strings |
| `invitation`, `token` | The invitation the link belongs to: name, e-mail, kind, company, role | `ConfigboxInvitationHelper::getByToken()` | A `#__cbx_invitation` row plus `company_name`, `company_type`, `effective_status` (`ConfigboxInvitationHelper::load()`); no generated shape |
| `purpose`, `storeName`, `storeEmail` | What the invitation is for, in one sentence; the store's name and sales address | `prepareTemplateVars()`, `ConfigboxInvitationHelper::getStoreName()`, the store record | Strings |
| `rules`, `errors`, `failure`, `hostSetsPassword`, `signedInAsInvitee` | The password rules, what was wrong with the password sent, another failure, whether the website sets the password, whether the person is signed in as the invited account | `ConfigboxPasswordRules::getRules()`, the controller, `ConfigboxInvitationHelper::hostSetsPassword()` | Arrays with `key`, `text`, `min`; rule key => text; string; booleans |
| `urlForm`, `urlLogin`, `urlSignInHere`, `urlReset`, `urlHome` | Where the form goes and the links lead | `KLink::getRoute()`, the platform | Strings |

## Parts and what they read

Every file in `views/commerce2partner/tmpl/` is a part of its own, loaded with `$this->renderView('<part>')`.
A copy in `data/customization/templates/commerce2partner/<part>.php` replaces that part alone and the others
stay core's; a copied `default.php` still finds every tab. A part reads only from `$this`, the partner view.
What one part hands to the next is a property it sets right before rendering it (`filterBar`,
`customerField`, `changePart`), so an override that renders a part sets the same property first. How parts
are found, and the helpers for parts of another view: [Overriding views and templates](../com_configbox_overriding_views_and_templates.md#25-parts-overriding-one-piece-of-a-screen).

| Part | What it prints | Reads from `$this` | Loads |
|---|---|---|---|
| `default.php` | The states before the area (the introduction with its steps, the status card, the application form) and the area's frame: the head, the tab row, the open tab | `state`, `partner`, `employee`, `sections`, `fieldsBySection`, `values`, `fieldErrors`, `countries`, `accountValues`, `isRequestPage`, `urlApply`, `urlLogin`, `urlProducts`, `tab`, `tabs`, `tabUrls` | `portal_head`, `tab_<tab>`, `signed_in` (from the customer area); the tab row through `ConfigboxStorefrontCommerceHelper::renderAreaTabs()` |
| `portal_head.php` | The area's head: title, the company, **Configure a product**. `.c2p-portal-head-folds` folds it away below 768px (see the [customer area](customer-area.md#the-frame-on-every-tab)) | `partner`, `urlProducts` | – |
| `tab_overview.php` | On a phone **Configure a product** (`.c2p-phone-action`), the tiles, the earnings tile, Latest quotes | `urlProducts`, `stats`, `earnings`, `rates`, `currencyTile`, `quotes`, `tabUrls` | `currency_tile` (from the customer area), `list_quotes` |
| `tab_quotes.php` | The Quotes tab | `quotes`; sets `filterBar` from `getDocumentFilterBar('quotes')` | `list_filters`, `list_quotes`, `list_paging` (from the customer area) |
| `tab_orders.php` | The Orders tab | `orders`; sets `filterBar` from `getDocumentFilterBar('orders')` | `list_filters`, `list_orders`, `list_paging` (from the customer area) |
| `tab_customers.php` | Your customers, their filters, the customer form | `customers`, `listedCustomers`, `customerAddresses`, `customerAddress`, `customerFieldModes`, `editCustomer`, `editAddress`, `editUrls`, `customerQuoteUrls`, `customerOrderUrls`, `showCustomerForm`, `tabUrls`, `urlAddCustomer`, `urlSaveCustomer`; sets `filterBar` from `getCustomerFilterBar()` | `list_filters`, `customer_field` once per account field (with `customerField` set before each); the place fields through `ConfigboxStorefrontCommerceHelper::renderAddressPlaceFields()` |
| `tab_company.php` | The company, Your conditions, Your sales territories, then the colleagues, time zone and currency | `sections`, `fieldsBySection`, `values`, `factValues`, `rates`, `conditions`, `territoriesEnabled`, `territories`, `storeName` | `company_change` three times (with `changePart` = `button`, `status`, `dialog`), `colleagues`, `timezone_card`, `currency_card` (all but `colleagues` from the customer area) |
| `tab_activity.php` | The card around Agent activity | – | `ConfigboxViewAccountagentactivity::getPanelHtml(false)` |
| `tab_agents.php` | The AI agents tab | – | The view `agentaccess`: sets its `embedded`, runs its `prepareTemplateVars()` and renders its part `content` |
| `tab_security.php` | The Account tab | – | The view `accountsecurity`, the same way |
| `list_quotes.php` | The table of quotes (Overview and Quotes); rows `tr#commerce2-quote-row-<id>` | `quotes`, `quoteUrls`, `quotePdfUrls`, `partyId`, `dealStatusLabels`, `dealStageTitles` | – |
| `list_orders.php` | The table of orders; rows `tr#commerce2-order-row-<id>` | `orders`, `orderUrls`, `orderStatusLabels`, `hostOrderRefs`, `hostCharges`, `deductionsByOrder`, `partyId` | – |
| `list_filters.php` | The filter bar of Quotes, Orders and Customers, and the phone's **Filter** button | `filterBar` (`tab`; `search` with `value`, `hint`; `selects`, each `name`, `label`, `options` value => text, `selected`; a select's first option filters nothing), `tabUrls` | – |
| `customer_field.php` | One account field of the customer form (e-mail, phone, VAT ID) | `customerField` (`name`, `label`, `type` `email`/`tel`/`text`, `value`, `mode` `hidden`/`optional`/`required`, `autocomplete`); prints nothing when hidden | – |
| `colleagues.php` | Accounts in this company, the invitations, the invite and role forms | `colleagues`, `roles`, `isSupervisor`, `employeeVisibility`, `openInvitations`, `editColleague`, `showInviteForm`, `colleagueEditUrls`, `colleagueRemoveConfirms`, `partyId`, `urlColleagueInvite`, `urlColleagueRole`, `urlColleagueSuspend`, `urlColleagueReactivate`, `urlColleagueRemove`, `urlInvitationWithdraw` | `colleague_roles_help` (twice) |
| `colleague_roles_help.php` | What employees and supervisors may do | `roles`, `employeeVisibility` | – |
| `quotedialog.php` | Not this page: the configurator's "Add to a quote" dialog | `dialogQuotes`, `dialogQuotesCut`, `dialogShowsPrices`, `dialogAsksCustomer`, `dialogAsksReference` | `quotedialog_customer` (a sales partner), `quotedialog_reference` (everybody) |
| `quotedialog_customer.php` | The dialog's "Who is the quote for?" | `dialogCustomerSelectHtml`, `dialogHasCustomers` | – |
| `quotedialog_reference.php` | The dialog's reference and note of a new quote, for customers and sales partners (partners since 4.2); the note stands on Approvals and on the pricing page | – | – |
| `tabs.php` | The tab row of both areas | Not `$this`: the local variables of `renderAreaTabs()`, `$tabs`, `$urls`, `$active`, `$counts`, `$label`, `$id` | – |
| `address_place.php` | Postal code, city, country, state and county of an address form, in both areas | Not `$this`: the local variables of `renderAddressPlaceFields()`, `$place`, `$postalCode`, `$city`, `$modes` | – |

`default.xml` beside them is the menu item's definition, not a part. The quote dialog is described with
the [configurator](configurator.md#the-finish-buttons).

**From the customer area.** `currency_tile.php`, `currency_card.php`, `timezone_card.php`,
`company_change.php` and `list_paging.php` have one home, `views/commerce2customer/tmpl/`. This view renders
them with `$this->renderPartOf('commerce2customer', '<part>')`: they are looked up like its own parts, but in
the customer area's folders, and `$this` in them is the partner view. Override them in
`data/customization/templates/commerce2customer/`; the override changes both areas
([what they read](customer-area.md#parts-and-what-they-read)).

The customer form prints the fields a store added to the address with
`ConfigboxAddressStoreFields::renderFields()` (part `commerce2customer/address_store_fields.php`; see
[A field on the address](../com_configbox_extending_stock_models.md#45-a-field-on-the-address-the-commerce-checkout-and-the-areas)).

**Not loaded by a view.** `tabs.php` and `address_place.php` are included by
`ConfigboxStorefrontCommerceHelper::renderAreaTabs()` and `renderAddressPlaceFields()` through
`KenedoView::findPartPath()`, which looks in the customization folder first: a copy in
`data/customization/templates/commerce2partner/` is used in both areas.

**A tab of the store's own.** `default.php` renders `tab_<name>.php` for the open tab; the tabs are the
array `preparePortal()` builds. To add one, override the view class as
[Overriding controllers and models](../com_configbox_overriding_controllers_and_models.md) describes, and put
`tab_<name>.php` in `data/customization/templates/commerce2partner/`.

## Technical details

Where a coding agent looks:

- Change the markup: [Overriding views and templates](../com_configbox_overriding_views_and_templates.md), with the parts in [Parts and what they read](#parts-and-what-they-read).
- Restyle: [the design guide](../com_configbox_storefront_design.md) for tokens and component classes, [Assets and AMD](../com_configbox_assets_and_amd.md) for `custom.css` (the area's `c2p-*` classes live in `commerce2-partner.css`).
- Add behaviour: [Assets and AMD](../com_configbox_assets_and_amd.md) for your own modules and `cbViewInjected` (fired after a form replaces the tab); server-side reactions in [Events and observers](../com_configbox_events_and_observers.md).
- Change a text: [Language overrides](../com_configbox_language_overrides.md), with the texts quoted above.
- Change what a request does: [Overriding controllers and models](../com_configbox_overriding_controllers_and_models.md) (controllers `commerce2partner`, `commerce2partnerrequest`, `invitation`, `agentaccess`, `machineaccess`, `accountsecurity`, `accountagentactivity`).
- The AI agents, Agent activity and Account tabs: [Agent access and order approval](../../technical/com_configbox_agent_access_and_order_approval.md), [the storefront MCP server](../../technical/com_configbox_storefront_mcp.md), [Machine access](../../technical/com_configbox_machine_access.md), [API tokens and scopes](../../technical/com_configbox_api_tokens_and_scopes.md), [Customer webhooks](../../technical/com_configbox_customer_webhooks.md), [the agent activity log](../../technical/com_configbox_agent_activity_log.md), [Account security](../../technical/com_configbox_account_security.md).
- What the screen is for: [US-6a.1 to US-6a.6](../../functional/com_configbox_user_stories.md#epic-6a--sales-partners-and-company-accounts-commerce); what decides its variants: [who the visitor is](../../functional/com_configbox_storefront_screens.md#13-who-the-visitor-is) and [the screens](../../functional/com_configbox_storefront_screens.md#4-the-screens).

- The area's forms post to its own address, and `ConfigboxControllerCommerce2Partner::display()` and `displayDocumentOrRunAct()` pass them on: `tab=apply` to `apply()`, `tab=customers&act=save` to `saveCustomer()`, `tab=company&act=change-request` and `change-withdraw` to `requestCompanyChange()` and `withdrawCompanyChange()`, the colleague actions (`act=colleague-invite`, `colleague-role`, `colleague-suspend`, `colleague-reactivate`, `colleague-remove`, `invitation-withdraw`) to `runColleagueAct()`, `act=timezone` and `act=currency` to `saveTimeZone()` and `saveCurrency()`; a quote's or an order's address (`quote_id`, `order_id`, with an `act=` from `ConfigboxCommerce2Partner::DOCUMENT_ACTS`) to the quote and order controllers. `apply()`, `saveCustomer()`, `requestCompanyChange()` and `withdrawCompanyChange()` are public and so answer a `task=` as well, but the stock templates send `task=` only for the configurator's quote dialog (`getQuoteDialog`, `putConfigurationInQuote`) and the customer search of its customer select (`findCustomers`). The invitation form posts back to its own address.
- Each tab is a part, `tab_<tab>.php` (`overview`, `quotes`, `orders`, `customers`, `company`, `activity`, `agents`, `security`), rendered by `default.php` with `renderView()`. The AI agents and Account tabs render the `agentaccess` and `accountsecurity` views with their `content` template; that content's root carries `.kenedo-embedded-view` and the embedded view's own init calls (`KenedoView::getEmbeddedViewAttributes()`), which `configbox/main` runs like a view's.
- The parts shared with the customer area (`currency_tile.php`, `company_change.php`, `timezone_card.php`, `currency_card.php`, `signed_in.php`, `list_paging.php`) live in `views/commerce2customer/tmpl/` and are rendered with `$this->renderPartOf('commerce2customer', '<part>')`.
- `address_place.php` (the address fields' postal code, city, country, state, county) and the tab row `tabs.php` (both areas, through `ConfigboxStorefrontCommerceHelper::renderAreaTabs()`) are included by `helpers/storefrontcommerce.php` through `KenedoView::findPartPath()`, customization folder first.
- **Show more.** `preparePortal()` counts the quotes or orders that match the filters, reads `ConfigboxViewCommerce2Partner::PAGE_SIZE` (25) rows or what `show` asks for (`ConfigboxStorefrontCommerceHelper::getShowCount()`: an older `page=N` gives N × 25, at most 1000) plus one, and `makePaging()` fills `$this->paging`; `getListUrl($tab, $show)` builds the address with the filters in use. `configbox/storefrontarea::initListMoreEach` fetches it with `output_mode=view_only`, appends the new rows of `table[data-list]` (by their `id`), replaces `.c2p-list-more`, then fires `cbx:list-rows-added` on `window` (`detail.table`, `detail.firstRow`) and the jQuery event `cbViewInjected`. An override of `list_quotes.php` / `list_orders.php` keeps `data-list` and the row ids. The details are in the [customer area's Technical details](customer-area.md#technical-details).
- The phone's filter fold: `configbox/storefrontarea::initFilterFoldEach` marks each `form.c2p-filters` with a `.c2p-filter-toggle` as `.has-fold`; below 576px the fields (`.c2p-filters-fields`) show only while the form has `.is-open`. An override of `list_filters.php` keeps the button as a direct child of the form.
- Init calls, once: `configbox/customerform::initCustomerForm`, `configbox/signout::initSignOut`, `configbox/xhrforms::initXhrForms`, `configbox/formmodal::initFormModals`, `configbox/accountSecurity::initSection`, `configbox/commerce2companychange::initCompanyChangeDialog`; each: `configbox/customerform::initAddressSelectsEach`, `configbox/storefrontarea::initFilterSelectsEach`, `::initFilterFoldEach`, `::initListMoreEach`, `::initFormJumpEach`, `::initTabsEach`, `::initSectionLinksEach`, `configbox/formissues::initEach`.
- The application page (`commerce2partnerrequest`) has no view class of its own: its controller extends the partner controller and renders the `commerce2partner` view.
- Forms that change something carry `data-xhr-form`: `configbox/xhrforms` sends them, then fetches the page again and replaces the view (`cbViewInjected`).

The override paths per platform are in [Overriding views and templates](../com_configbox_overriding_views_and_templates.md); scripts in [Assets and AMD](../com_configbox_assets_and_amd.md).

## Settings that change it

| Setting | Where | Effect |
|---|---|---|
| **Turn on sales partners** | Settings › Sales partners | Whether the area exists |
| **What the application asks for** | Settings › Sales partners | The application form |
| **Approve the colleagues a supervisor invites** | Settings › Sales partners | Invitations wait for the store |
| **Product list for the button Configure a product**, else **Product List for continue shopping** | Settings › Sales partners; Settings › Checkout | The header button; hidden with neither, or when that list is gone or unpublished |
| **Commission**, **Share of the overage** | Settings, company record | Earnings tile, You earn |
| **Pricing**, **May place orders**, **Employees see** | Company record | Waiting for our prices, ordering, what employees see |
| **Partners need to name their customers** | Settings › Sales partners | "Not disclosed" customers |
| **Enable sales partner territories** | Settings › Sales partners | Territories |
| **Let customers connect their own AI assistant**, AI agents per account kind | Settings › Customers' AI Assistants | AI agents and Agent activity tabs |
| **Invitation links are valid for** | Settings › Invitations | Dead links |

## Easy to overlook

- "You earn" and the earnings tile are always there, also for a partner without commission or
  overage.
- Deal filters exist on the Quotes tab only.
- Customer counts are links into the filtered Quotes and Orders tabs.
- A quotes-only partner has the same tabs; what differs is the "Ordering" condition and that its
  customers place the orders.
- Flows: [Becoming a sales partner](flows.md#becoming-a-sales-partner),
  [Quoting for a partner's customer](flows.md#quoting-and-ordering-for-a-partners-customer).
