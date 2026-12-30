---
description: "The Commerce customer area for designers, screen by screen: the frame (header, tabs, phone menu), Overview, Quotes, Orders, Approvals, Addresses, Company with its states and the Edit company details dialog, Agent activity, AI agents and Account, plus the company request page, every empty state and message, the phone layout and the settings that change it."
---

# Customer area

The signed-in direct customer's home: their quotes and orders, addresses, their company account
with colleagues and limits, approvals, AI assistants and sign-in security. It is one view with nine
tabs, and each tab is a screen of its own, with its own address. US-6a.7, US-6a.8, US-6a.10.

| | |
|---|---|
| **Views** | `commerce2customer` (every tab, and the company request page `commerce2customerrequest`), with `agentaccess` (AI agents), `accountagentactivity` (Agent activity) and `accountsecurity` (Account) inside it; `commerce2unavailable` |
| **Addresses** | `customer-area`, then `/quotes`, `/orders`, `/approvals`, `/addresses`, `/company`, `/activity`, `/ai-agents`, `/security` (the menu item's own path comes first) |
| **Reached from** | [Sign-in](classic-quotes-and-account.md#sign-in) (the first stop after signing in, and its "Customer area" link), the back links of the [quote](quote-and-order.md#the-quote) and [order](quote-and-order.md#the-order) pages ("To your orders"), the [approvals page](more-commerce-pages.md#approvals), the e-mail that the company account is ready; see [How it connects](#how-it-connects) |
| **Leads to** | The [quote](quote-and-order.md#the-quote) and [order](quote-and-order.md#the-order) pages and their PDFs, the [approvals page](more-commerce-pages.md#approvals), the [product list](product-list.md) (**Configure a product**), the store's home (**Log out**) |
| **Exists when** | Commerce is on. A guest gets the sign-in page ("Please sign in to get to your customer area."). Partner people are sent to the [partner area](partner-area.md). |
| **Look** | Storefront design: the tokens and components of `storefront.css`, light and dark, with the areas' own parts (frame, tabs, tiles, lists, forms; the `c2p-*` classes) in `commerce2-partner.css`. Lists use `cb-line-cards` on phones. |
| **Templates** | The frame: `views/commerce2customer/tmpl/default.php` (the head, then the tab row, then the part `tab_<tab>.php`); the tab row is `views/commerce2partner/tmpl/tabs.php`, printed by `ConfigboxStorefrontCommerceHelper::renderAreaTabs()` (a copy in `data/customization/templates/commerce2partner/tabs.php` replaces it). Without the area (the request page, signed out) the same `default.php` prints the introduction and `companyaccount.php`. View class `src/Customer/Views/Commerce2CustomerView.php`. Each tab: see its block; every part and what it reads: [Parts and what they read](#parts-and-what-they-read). Not available: `views/commerce2unavailable/tmpl/default.php` |
| **Root element** | `div.cb-content.kenedo-view.view-commerce2customer.commerce2-partner-view.commerce2-customer-view.commerce2-company-view` + state classes `.commerce2-customer-state-<signed_out, visitor, request, area>`, `.commerce2-customer-tab-<tab>`, `.commerce2-company-state-<none, member, partner, pending, rejected>`; the head `header.c2p-portal-head` (`.c2p-portal-title`, `.c2p-portal-actions`), the tab row `.c2p-tabs.c2p-area-tabs` (`.c2p-tab.c2p-tab-<tab>`, `.is-active`, `.c2p-tab-count`, `.c2p-tabs-more`, `.c2p-tabs-toggle`); the request page `header.c2p-hero` with `ol.c2p-steps`. Each tab: see its block |
| **Styles** | `assets/css/storefront.css` (tokens, `cb-*` components), `assets/css/commerce2-partner.css` (the areas' parts, scoped to `.commerce2-partner-view`, on the tokens), `assets/css/accountsecurity.css`, `tom-select.bootstrap5.css`; Agent activity adds `assets/css/agent-activity.css` |
| **Scripts** | The view loads the same calls on every tab (the list is in [Technical details](#technical-details)). The frame's own: `configbox/storefrontarea::initTabsEach` (the tab row, **More**, the phone's tab button) and `configbox/signout::initSignOut` (**Log out**). Each tab: see its block |
| **Requests** | Page: `option=com_configbox&view=commerce2customer&tab=<tab>` (no `tab` for the Overview); **Log out** through `configbox/signout`; request page `view=commerce2customerrequest`. Each tab: see its block |
| **Data** | The frame: `$this->tabs`, `tabUrls` and `tabCounts` (from `ConfigboxCommerce2CustomerArea::getTabs()`), `$this->membership` (the person's place in a company, or `null`), `companyState` and `personName`. Each tab: see its block. See [Data](#data) |
| **Texts** | The frame: `COMMERCE2_CUSTOMER_AREA_TITLE`, `COMMERCE2_CUSTOMER_BADGE_*`, `COMMERCE2_PARTNER_NEW_QUOTE`, the tab names (`COMMERCE2_PARTNER_TAB_*`, `COMMERCE2_CUSTOMER_TAB_*`, `AGENTLOG_TITLE`, `AGENT_PAGE_TITLE`, `ACCOUNT_TAB_TITLE`), the tab row `COMMERCE2_AREA_*`; the request page `COMMERCE2_COMPANY_*`, `COMMERCE2_CUSTOMER_STEP_*`. Each tab: see its block. Most keys have an English default; override in `language_overrides/<tag>/overrides.ini` |

Pictures taken in a demo store, in light and dark
(the docs show the one that matches your reading theme). They show a company administrator unless a
caption says otherwise; names and e-mail addresses are demo data. The pictures show the area before its redesign moved it into the storefront design; new ones follow.

## Questions for this screen

Ask these after the [nine questions](../com_configbox_storefront_design.md#1-questions-to-ask-before-designing-a-screen)
about the store. If nobody answers, use the defaults in brackets.

1. Which **tab**? Design the frame once, then the tab. *(Overview)*
2. Does the person buy for themselves or belong to a **company account**, and as buyer, approver or
   administrator? *(for themselves)*
3. Are **company accounts** on request or open to everyone? It decides what the Company tab shows.
   *(open to everyone)*
4. Is there anything yet: quotes, orders, approvals waiting? Design the empty tab too. *(some of each)*
5. May customers connect their own **AI assistant**, and set up **webhooks**? *(no: the tabs AI agents and
   Agent activity are missing)*
6. Is there a list for the button **Configure a product**, and more than one currency? *(a list, one currency)*

The wording of this screen, text by text: [Default texts](texts/customer-area.md).

## The frame, on every tab

![The customer area's frame and Overview tab on a wide screen: on one line the title "Customer area", the company name and the button Configure a product; under it the tab row Overview, Quotes, Orders, Approvals with a count, Addresses, Company, Agent activity, AI agents, Account.](img/customer-overview-1440.webp)

*The customer area's frame and Overview tab · wide screen, 1440 px*

1. **Header**, one line: "Customer area" with the company name beside it (for a private customer their
   own name, and "Company account requested" while that request waits); on the right **Configure a
   product**. A long name is cut with "..." and stands in full in its `title`. On a narrow tablet
   the "Company account requested" badge moves under the title. The person's role is on the [Company](#company) tab.
2. **Tabs** (links; the current one is marked): Overview, Quotes, Orders, Approvals (members of a
   company account, with a count of what waits for this person to decide), Addresses, Company, and where switched on Agent
   activity, AI agents and Account. Only Approvals carries a count.
3. **The tab** (below).

On a phone, or when fewer than three tabs fit, the tab row becomes **one button** with the current
tab's name (and the approvals count); it opens the list of tabs. Tabs that do not fit on a wider
screen go into **More**.

**Below 768px the head folds away**: the tab button is the first thing in the area, **Log out** is the
last entry of its list, and **Configure a product** leads the Overview (`p.c2p-phone-action`). The title
stays for a screen reader.

**Log out** stands at the end of the Account tab with "Signed in as" (the part `signed_in.php`,
`.c2p-area-signed-in`, for both areas); where the platform has no Account tab, at the end of every tab. It is
hidden while the tab row is one button, whose list has **Log out**.

The head is the part `portal_head.php` with the class
`.c2p-portal-head-folds`; an override without that class keeps the head on a phone (and the Overview's
own button then stays hidden). The same holds for the [partner area](partner-area.md).

![The tab menu opened on a phone: a button "Overview" with the count 1, and below it the list Overview, Quotes, Orders, Approvals 1, Addresses, Company, Agent activity, AI agents, Account and, set apart at the end, Log out.](img/customer-tabs-phone-menu-390.webp)

*The tab menu opened · phone, 390 px wide*

### Interactions

The frame is the same on every tab. Every tab is a page of its own: switching tabs loads the page,
and the browser's Back goes to the tab before.

| Control | What happens | Feedback | Afterwards | Phone |
|---|---|---|---|---|
| A tab in the row | Loads the tab's address | The current tab is marked (`aria-current="page"`); Approvals shows the number of quotes waiting for this person | That tab, at the top of the page | Below 768px the row gives way to the tab button |
| **More** | Opens the list of the tabs that did not fit; the current tab always stays in the row | `aria-expanded` on the button; it carries the summed count of the tabs inside it, read out as "%s waiting" | ↓ and ↑ open the list and move through it, Home and End jump to the ends. Esc closes it and puts the focus back on the button; a click elsewhere or tabbing out closes it. | Not used: the tab button takes its place |
| The tab button | Names the current tab, with its count; opens the list of every tab | As **More**; read out with "show all pages" | As **More** | Always below 768px; on wider screens too when fewer than three tabs fit |
| **Log out** (end of the Account tab) | Signs out | The button is disabled and reads "Logging out..." | The store's home page, also when the request failed | Last entry of the tab button's list |
| **Configure a product** | Loads the product list chosen in the settings | Normal link | [Product list](product-list.md) | Same |
| Any tab, while the store requires a second sign-in step that is not set up | The server sends the visitor to the Account tab instead | None | [Account](#account), opening with "Protect your account" | Same |

**Forms on every tab.** Every form that changes something is sent without a page load. Where a row
below says "Asks", the browser's own confirm box comes first (OK, Cancel). A field typed in is checked as
it is left, every field again on sending: "Please fill in this field.", "That e-mail address is not valid.", and
above the form "One field needs your attention - it is marked below." or "%s fields need your
attention - they are marked below."; the focus goes to the first marked field. While a form is on its
way its button shows a spinner (`.is-busy`, `aria-busy`), a form with fields says "Saving..." next to
it, and it cannot be sent twice. What the server refuses is marked under each field it names; a
sentence without a field goes above the form, or, for a one-button action such as **Remove**, into a
red notice at the foot of the window ("That did not work. Please try again." when the server gave no
reason). Once saved, the tab is fetched again and
replaces the old one in place, and the server's sentence shows for five seconds in a notice at the
foot of the window (`role=status`); the focus is not moved unless a row says so. A session that ended
meanwhile answers "Please sign in to get to your customer area." Without the area's script every form
posts the plain way and the page reloads. Opening a quote or order that is gone or not the visitor's
lands back on the list with "That quote is not available to you." or "That order could not be found."

## Overview

| | |
|---|---|
| **Address** | `customer-area` (the menu item's path); `view=commerce2customer`, no `tab` (or `tab=overview`) |
| **Who sees it** | Everybody in the area; it is the tab the area opens with |
| **View** | `commerce2customer` (`ConfigboxViewCommerce2customer`) |
| **Templates** | `tab_overview.php`, with `list_quotes.php` and `list_orders.php` (the tables), `list_empty.php` (no quotes yet) and `currency_tile.php` |
| **Root element** | `.commerce2-customer-tab-overview`; `section.c2p-tiles.c2p-tiles-even.commerce2-customer-overview` with `a.c2p-tile` (`.is-waiting` on approvals, `.c2p-tile-currency.commerce2-currency-tile`, `.c2p-tile-hint.commerce2-customer-company-teaser`); `section.commerce2-customer-latest-quotes` and `.commerce2-customer-latest-orders` with `table.c2p-table.cb-line-cards`; empty `.c2p-empty` |
| **Scripts** | None of its own: everything is a link |
| **Requests** | None; links to the other tabs, the quote and order pages and their PDFs (`ConfigboxCommerce2Partner::getDocumentLink()`) |
| **Data** | `$this->stats` (counts `openQuotes`, `orders`, `approvals`, `addresses`, `people`; built in `prepareArea()`), `$this->quotes` and `$this->orders` (the newest five each, `loadDocuments()`: rows of `#__cbx_quote` and `#__cbx_order`), `quoteUrls`, `quotePdfUrls`, `orderUrls`, `orderPdfUrls`, `$this->currencyTile` (`ConfigboxDocumentCurrency::getTileState()`: `code`, `name`, `isDefault`, `canEdit`, `forCompany`; `null` with one currency). See [Data](#data) |
| **Texts** | `COMMERCE2_PARTNER_STAT_*`, `COMMERCE2_CUSTOMER_STAT_*`, `COMMERCE2_CUSTOMER_TEASER_*`, `COMMERCE2_PARTNER_LATEST_QUOTES`, `COMMERCE2_CUSTOMER_LATEST_ORDERS`, `COMMERCE2_CUSTOMER_NO_QUOTES`, `COMMERCE2_CUSTOMER_NO_ORDERS`, `CURRENCY_TILE_*`, the list columns `COMMERCE2_STORE_*` |

Tiles: **Open quotes**, **Orders**, **Waiting for your approval** (highlighted while something
waits), the **Preferred currency** with Change (only with more than one store currency),
**Addresses**, and **People in your company**, or for a private customer the teaser "Ordering for a
company?". Then **Latest quotes** and **Latest orders**, five each, with **All quotes** and **All
orders**.

![The Overview tab on a phone: the tab button first, Configure a product, tiles two per row, then the latest quotes as cards.](img/customer-overview-390.webp)

*The Overview tab · phone, 390 px wide*

### Interactions

Everything on the Overview is a link; nothing changes data here.

| Control | What happens | Feedback | Afterwards | Phone |
|---|---|---|---|---|
| Tile **Open quotes**, **Orders**, **Waiting for your approval**, **Addresses**, **People in your company** | Loads the matching tab | The approvals tile is highlighted (`.is-waiting`) while something waits | [Quotes](#quotes), [Orders](#orders), [Approvals](#approvals), [Addresses](#addresses), [Company](#company) | Same |
| Tile **Preferred currency** (**Change**, or **See details** for a member who may not change it) | Loads the tab that holds the currency card: Company for a member of a company account, Addresses otherwise | Hovering shows the currency's name, or "Store default (%s)" | The card "Your currency" or "Your company's currency" is scrolled to just below the site's sticky header | Same |
| Tile **Ordering for a company?** (or **Company account requested**) | Loads the Company tab | Normal link | [Company](#company), with the set-up or request form, or the request's state | Same |
| A quote or order number, **View** | Loads the document's page inside the area's address | Normal link | [The quote](quote-and-order.md#the-quote) or [the order](quote-and-order.md#the-order); its back link leads here again | Each row is a card |
| **PDF** | Opens the PDF in a new browser tab | None | The area stays open in its tab | Same |
| **All quotes**, **All orders** | Load the tab | Normal link | [Quotes](#quotes), [Orders](#orders) | Same |
| **Configure a product** under "No quotes yet" | Loads the product list | Normal link | [Product list](product-list.md) | Same |

## Quotes

| | |
|---|---|
| **Address** | `customer-area/quotes`; `view=commerce2customer&tab=quotes`, with `filter_q`, `filter_status` and `show` (how many rows; an older address with `page=N` shows N × 25) |
| **Who sees it** | Everybody in the area; a member of a company account sees the colleagues' quotes too |
| **View** | `commerce2customer` (`ConfigboxViewCommerce2customer`) |
| **Templates** | `tab_quotes.php`, with `list_filters.php` (the filter bar), `list_quotes.php` (the table), `list_paging.php` (the count and **Show more**) and `list_empty.php` (the empty note) |
| **Root element** | `.commerce2-customer-tab-quotes`; `section.cb-card.c2p-card.commerce2-customer-quotes` > `form.c2p-filters.commerce2-customer-filters`, `table.c2p-table.cb-line-cards.commerce2-customer-quotes-table` (links `.c2p-doc-number`, `.commerce2-customer-quote-open`, `.commerce2-customer-quote-pdf`; the second badge `.commerce2-customer-quote-approval`; the table carries `data-list="quotes"`, each row `id="commerce2-quote-row-<id>"`), `div.c2p-list-more` (`p.c2p-list-count`, `a.c2p-list-more-btn`) and `p.c2p-list-more-status[role=status]`; the phone's fold `button.c2p-filter-toggle` (`.c2p-filter-count`) around `div.c2p-filters-fields`; empty `.c2p-empty.commerce2-customer-quotes-empty` |
| **Scripts** | `configbox/storefrontarea::initFilterSelectsEach` (Status as a searchable select), `::initFilterFoldEach` (the phone's **Filter** button), `::initListMoreEach` (**Show more**) |
| **Requests** | The filter form is a GET to the tab (`filter_q`, `filter_status`); **Show more** links to the tab with `show` 25 higher, filters kept, and the script fetches that address with `output_mode=view_only` |
| **Data** | `$this->quotes` (the newest 25, or as many as `show` asks for, at most 1000; `loadDocuments()` with the filters of `filterSql()`: rows of `#__cbx_quote`), `$this->filters` (`status`, `q`), `$this->paging` (`total`, `shown`, `urlMore`, `''` once all are shown; from `ConfigboxStorefrontCommerceHelper::makePaging()`), `$this->quoteStatusLabels` (`ConfigboxStorefrontCommerceHelper::getQuoteStatusFilter()`), `quoteUrls`, `quotePdfUrls`, `showsNet`. Each row's badge comes from `ConfigboxStorefrontCommerceHelper::getQuoteState()` in `list_quotes.php`. See [Data](#data) |
| **Texts** | `COMMERCE2_CUSTOMER_FILTER_*`, `COMMERCE2_PARTNER_FILTER_*`, `COMMERCE2_FILTER_TOGGLE`, `COMMERCE2_FILTER_ACTIVE_COUNT`, `COMMERCE2_LIST_SHOWING`, `COMMERCE2_LIST_SHOW_MORE`, `COMMERCE2_LIST_LOADING`, `COMMERCE2_CUSTOMER_NO_QUOTES*`, `COMMERCE2_CUSTOMER_COLUMN_*`, `COMMERCE2_STORE_QUOTE_*`, `COMMERCE2_STORE_TOTAL_*` |

![The Quotes tab: a filter bar with Search ("Number, reference or colleague"), Status ("Every status") and Show; the table Quote (number, date and reference), Status (badges such as Price requested, Open with "Waits for approval", Ready to accept, Ordered, Expired), Created by, Net total ("follows" while the price is requested), Valid until, and View and PDF per row.](img/customer-quotes-1440.webp)

*The Quotes tab · wide screen, 1440 px*

- **Filters**: Search, Status (Every status, Price requested, Open, Accepted, Declined by us,
  Returned for changes, Expired, Ordered), **Show**. The filter bar is hidden while the
  list is empty and unfiltered. On a phone the fields fold behind one **Filter** button, which shows
  how many filters are in use.
- Search and filters work over all quotes, not only the ones shown.
- **Columns**: Quote (number, date, the customer's reference), Status (one or two badges), Created
  by, Net total (company members) or Total (private customers), Valid until, **View** and **PDF**.
- The newest 25, then "Showing %s of %s" and **Show more**, which adds the next 25 under the list.

![The Quotes tab on a phone: a Filter button that opens the filters, then each quote as a card with labelled lines (Status, Created by, Net total, Valid until) and View and PDF.](img/customer-quotes-390.webp)

*The Quotes tab · phone, 390 px wide*

### Interactions

The filters are a plain form: **Show** loads the tab again with the filters in its address, so a
filtered list can be bookmarked and Back returns to the list before.

| Control | What happens | Feedback | Afterwards | Phone |
|---|---|---|---|---|
| **Search** | Typing only; nothing is sent until **Show** or Enter | Placeholder "Number, reference or colleague" (company members) or "Number or reference" | – | Full width |
| **Status** | A searchable select; "Every status" takes the filter off | The select's own list | – | Full width |
| **Show** (or Enter in Search) | Loads the tab with `filter_q` and `filter_status`, from page 1 | Normal page load | The filtered list, or "No quote matches your search." with **Show all** | Full width |
| **Show all** | Loads the tab without filters | Normal link | The whole list | Same |
| **Show more** | Adds the next 25 under the list without loading the page: the longer list (`show=`, filters kept) is fetched and its new rows are put under the old ones | The button reads "Loading…" and is busy; then the count reads "Showing 50 of 57", and the status line reads it out | The focus goes to the first new row's link; the address names the longer list, so a reload keeps it. The button is gone once all are shown. Without the script, or when the fetch fails, the longer list opens as a page at the first new row | Full width |
| **Filter** | Opens or closes the filter fields | `aria-expanded`; the number of filters in use beside the word | Opened, the focus goes into the first field. The fold starts closed, also with filters in use | Below 576px only; without the script the fields stay open |
| A quote number, **View** | Loads the quote page | Normal link | [The quote](quote-and-order.md#the-quote); its back link returns to this list as it was | Each quote is a card with labelled lines |
| **PDF** | Opens the quote's PDF in a new browser tab | None | The list stays open | Same |
| **Configure a product** under "No quotes yet" | Loads the product list | Normal link | [Product list](product-list.md) | Same |

## Orders

| | |
|---|---|
| **Address** | `customer-area/orders`; `view=commerce2customer&tab=orders`, with `filter_q`, `filter_status` and `show` (as on Quotes) |
| **Who sees it** | Everybody in the area; a member of a company account sees the colleagues' orders too |
| **View** | `commerce2customer` (`ConfigboxViewCommerce2customer`) |
| **Templates** | `tab_orders.php`, with `list_filters.php`, `list_orders.php`, `list_paging.php` and `list_empty.php` |
| **Root element** | `.commerce2-customer-tab-orders`; `section.cb-card.c2p-card.commerce2-customer-orders` > `form.c2p-filters.commerce2-customer-filters`, `table.c2p-table.cb-line-cards.commerce2-customer-orders-table` (`.commerce2-customer-order-open`, `.commerce2-customer-order-pdf`; the shop's number `.c2p-order-host-number`; `data-list="orders"`, rows `id="commerce2-order-row-<id>"`), `div.c2p-list-more` as on Quotes, the phone's fold as on Quotes; empty `.c2p-empty.commerce2-customer-orders-empty` |
| **Scripts** | `configbox/storefrontarea::initFilterSelectsEach`, `::initFilterFoldEach`, `::initListMoreEach` |
| **Requests** | As Quotes: a GET filter form to the tab, `show` for **Show more** |
| **Data** | `$this->orders` (the newest 25, or as many as `show` asks for; `loadDocuments()`: rows of `#__cbx_order`), `filters`, `paging`, `$this->orderStatusLabels` (`ConfigboxCommerceEnums::orderStatus()`), `orderUrls`, `orderPdfUrls`; where the host shop places the orders (Magento) `$this->hostOrderRefs` (order id => the shop's number, `ConfigboxStorefrontCommerceHelper::hostOrderRefsOf()`) and `$this->hostCharges` (order id => what the shop charges, `hostOrderCharges()`). See [Data](#data) |
| **Texts** | As Quotes, with `COMMERCE2_CUSTOMER_NO_ORDERS*`, `COMMERCE2_PARTNER_ORDER_NUMBER`, `COMMERCE2_PARTNER_PAID`, `COMMERCE2_STORE_HOST_*` |

![The Orders tab: Search and Status filters and Show; the table Order no. (with reference), Status (Confirmed, Shipped with "paid", Completed with "paid"), Ordered by, Net total, Date, View and PDF.](img/customer-orders-1440.webp)

*The Orders tab · wide screen, 1440 px*

The same frame as Quotes. Status filter: Pending, Confirmed, Partly shipped, Shipped, Completed, Cancelled. A second
badge shows the payment ("paid").

The column **Delivery** is there while at least one order on the page has a parcel: the state of the order's parcels as a badge,
with the expected day or how many have arrived, or "Not shipped yet" (`td.c2p-order-delivery`; `$this->shipmentsByOrder`, drawn by the service
`ShipmentListCell`, see [Where people see them](../cbx_carriers_and_shipments.md#where-people-see-them)).

### Interactions

The Orders tab works like the Quotes tab: a plain filter form (folded behind **Filter** on a phone),
the newest 25 orders with **Show more**, and links to each order and its PDF.

| Control | What happens | Feedback | Afterwards | Phone |
|---|---|---|---|---|
| **Search**, **Status**, **Show** | Load the tab with `filter_q` and `filter_status`, from page 1 | Normal page load | The filtered list, or "No order matches your search." with **Show all** | Full width |
| **Show all** | Loads the tab without filters | Normal link | The whole list | Same |
| **Show more** | Adds the next 25 under the list, filters kept | "Loading…", then "Showing 50 of 57" | The focus on the first new order; without the script the longer list opens as a page | Full width |
| **Filter** | Opens or closes the filter fields | `aria-expanded`, the number in use | – | Below 576px only |
| An order number, **View** | Loads the order page | Normal link | [The order](quote-and-order.md#the-order); "To your orders" returns here | Each order is a card |
| **PDF** | Opens the order's PDF in a new browser tab | None | The list stays open | Same |
| **Configure a product** under "No orders yet" | Loads the product list | Normal link | [Product list](product-list.md) | Same |

## Approvals

| | |
|---|---|
| **Address** | `customer-area/approvals`; `view=commerce2customer&tab=approvals` |
| **Who sees it** | Members of a company account; `prepareArea()` takes the tab out for everybody else |
| **View** | `commerce2customer` (`ConfigboxViewCommerce2customer`) |
| **Templates** | `tab_approvals.php` |
| **Root element** | `.commerce2-customer-tab-approvals`; `section.cb-card.c2p-card.commerce2-company-approvals` with the count `.commerce2-company-approvals-count`, the headings `.commerce2-customer-approvals-mine` and `.commerce2-customer-approvals-others`, `table.c2p-table.cb-line-cards.commerce2-company-approvals-table` > `tr.commerce2-company-approval-row[data-quote-id]` (`.is-mine`), the button `a.button-commerce2-open-approval`, the link `.commerce2-customer-approvals-page`; empty `.commerce2-company-approvals-empty` |
| **Scripts** | None of its own |
| **Requests** | None; links to the quote pages and to the approvals page (`ConfigboxApprovals::getPageLink()`) |
| **Data** | `$this->pending` (`ConfigboxCommerce2Mandate::getPendingFor()`: rows of `#__cbx_quote` plus `requested_by_name`, `customer_name`, `may_decide` and `decision_blocker`), `quoteUrls`, and `tabCounts['approvals']` (how many this person may decide). Prepared on every tab, for the count. The same list as an AI agent reads it: [`cbx_shop_list_approvals`](../../technical/reference/storefront-mcp/cbx_shop_list_approvals.md). See [Data](#data) |
| **Texts** | `COMMERCE2_CUSTOMER_APPROVAL*`, `COMMERCE2_COMPANY_APPROVALS`, `COMMERCE2_COMPANY_DECIDE`, `COMMERCE2_COMPANY_LIMIT`, `COMMERCE2_APPROVAL_MAIL_REQUESTED_BY`, `COMMERCE2_CUSTOMER_NO_APPROVALS`, `APPROVALS_ALL_ON_PAGE` |

![The Approvals tab: "Waiting for an approval" with a count, the group "For you to decide" with one quote (number and the requester's note), Requested by, Waiting since, Net total, Limit and the button "Look at it and decide"; under it "Open a quote to see what is ordered, then approve or decline it there" and the link "All approvals that wait for you, on one page".](img/customer-approvals-1440.webp)

*The Approvals tab · wide screen, 1440 px*

- For every member of a company account; private customers do not have the tab. Which quotes land
  under **For you to decide** depends on the person's own limit: a colleague's order that is within
  it, or an order the person's own AI agent left above its limit. A buyer never decides their own
  request. Everything else that waits shows under **Waiting for another approver**.
- **For you to decide**: quote, the note of the person who asked, Requested by, Waiting since, Net
  total, their Limit, and **Look at it and decide**, which opens the quote, where they approve or
  decline.
- **Waiting for another approver**: what waits for somebody else.
- A link to the [approvals page](more-commerce-pages.md#approvals), which has everything one person
  may decide (shown to those who may decide something).
- Empty: "Nothing is waiting. An order above somebody's limit shows up here, and an approver decides
  on it."

### Interactions

Approving and declining happen on the quote page, not here; this tab only leads there.

| Control | What happens | Feedback | Afterwards | Phone |
|---|---|---|---|---|
| **Look at it and decide** (For you to decide) | Loads the quote page | A primary button | [The quote](quote-and-order.md#the-quote), with its approve and decline buttons; the person who asked is told by e-mail | Each quote is a card |
| **View**, a quote number (Waiting for another approver) | Loads the quote page | Normal link | [The quote](quote-and-order.md#the-quote), to read | Each quote is a card |
| **All approvals that wait for you, on one page** | Loads the approvals page | Normal link | [Approvals](more-commerce-pages.md#approvals); a quote opened from there leads "Back to approvals" | Same |

## Addresses

| | |
|---|---|
| **Address** | `customer-area/addresses`; `view=commerce2customer&tab=addresses`, with `act=new` (an empty form) or `act=edit&address_id=<id>` (that address in the form) |
| **Who sees it** | Everybody in the area; **Your currency** only for somebody without a company account (members have it on Company) |
| **View** | `commerce2customer` (`ConfigboxViewCommerce2customer`) |
| **Templates** | `tab_addresses.php`, with `timezone_card.php` and `currency_card.php`; the ZIP code, city, country, state and county fields are `views/commerce2partner/tmpl/address_place.php`, printed by `ConfigboxStorefrontCommerceHelper::renderAddressPlaceFields()` (a copy in `data/customization/templates/commerce2partner/address_place.php` replaces it) |
| **Root element** | `.commerce2-customer-tab-addresses`; `section.cb-card.c2p-card.commerce2-customer-addresses` > `ul.c2p-address-list` > `li.c2p-address.commerce2-customer-address[data-address-id]` (`.is-edited`; `.is-added` / `.is-saved` and `[data-xhr-focus]` on the one just saved) with `.c2p-address-actions`; `section.commerce2-customer-company-addresses` (`.commerce2-customer-company-address`); `form#commerce2-customer-address-form.c2p-form.commerce2-customer-address-form` (`.is-wanted` when the page opens at it); `form.commerce2-timezone-form`; `form#commerce2-currency-form.commerce2-currency-form` |
| **Scripts** | `configbox/xhrforms::initXhrForms` (every form), `configbox/customerform::initAddressSelectsEach` (country, state, county and city), `configbox/storefrontarea::initFormJumpEach` (**Add an address** and **Change**, `data-jump-to`), `configbox/formissues::initEach` |
| **Requests** | POST to the tab: `act=save` (with `address_id` when changing), `act=delete`, `act=default` (each with `address_id`), `act=timezone`, `act=currency`; handled by `ConfigboxControllerCommerce2customer` |
| **Data** | `$this->addresses` (`ConfigboxStorefrontCommerceHelper::projectAddresses()`: arrays with `addressId`, `label`, `recipientName`, `organization`, `line1`, `line2`, `postalCode`, `city`, `countryCode`, `phone`, `isDefaultBilling`, `isDefaultShipping`, plus `regionLine`, `urlEdit`, `urlDelete`, `urlDefault`), `$this->companyAddresses` (the same, with `regionLine`), `editAddress`, `$this->addressForm` (the form's values and its country, state, county and city), `$this->addressFieldModes` (field => hidden, optional or required, `ConfigboxStorefrontCommerceHelper::getAccountFieldModes()`), `showAddressForm`, `savedAddressId`, `savedAddressIsNew`, `addressRemoved` (the request's `address_saved`, `address_added`, `address_removed` the save sends back with), `ownTimeZone`, `$this->currencyState` (`ConfigboxDocumentCurrency::getPreferenceState()`: `target`, `canEdit`, `currentId`, `companyName`); all from `prepareAddresses()` and `prepareCurrency()`. The same addresses as an AI agent reads them: [`cbx_shop_list_addresses`](../../technical/reference/storefront-mcp/cbx_shop_list_addresses.md). See [Data](#data) |
| **Texts** | `COMMERCE2_CUSTOMER_ADDRESS_*`, `COMMERCE2_CUSTOMER_ADD_ADDRESS`, `COMMERCE2_CUSTOMER_EDIT_ADDRESS`, `COMMERCE2_CUSTOMER_NO_ADDRESSES`, `COMMERCE2_CUSTOMER_COMPANY_ADDRESSES_*`, `COMMERCE2_ADDRESS_*`, `TIMEZONE_CARD_*`, `TIMEZONE_FIELD_*`, `CURRENCY_CARD_*`, `CURRENCY_PREFERRED_*` |

![The Addresses tab: "Your addresses" with Add an address, the note "No addresses of your own yet…", "Your company's addresses" with the billing address card and its badges Invoice and Delivery, the form "Add an address" (Name of the address, Recipient, Company, Address lines, ZIP Code, City, Country, Save), and "Your time zone" with a select and Save.](img/customer-addresses-1440.webp)

*The Addresses tab · wide screen, 1440 px*

- **Your addresses** with **Add an address**; each card has **Change**, **Use by default** (while it
  is not yet the default for both invoice and delivery) and **Remove**.
- Company members also see **Your company's addresses**, with badges for their use (Invoice,
  Delivery), offered like their own.
- **Add an address**: name of the address, recipient, company, two address lines, ZIP code, city,
  country (the fields follow the **Customer fields** setting).
- **Your time zone** ("Decided by my address" or a zone), and for private customers **Your
  currency**.

### Interactions

The address form is always on the tab, below the cards: empty to add an address, filled to change one.

| Control | What happens | Feedback | Afterwards | Phone |
|---|---|---|---|---|
| **Add an address** | Scrolls to the empty form on this page (no page load), just below the site's sticky header | The form's heading "Add an address" takes the focus | The form; with a filled form on the page, the link loads the tab with an empty one | Same |
| **Change** on a card | Loads the tab with that address in the form (`act=edit`) | The heading reads "Change address"; the page opens at the form | The filled form, with **Cancel** | Same |
| **Save** (address form) | Sends the address | Spinner on the button and "Saving..."; missing fields marked; refused: "The address is incomplete." | "Address saved."; the list is brought into view at the saved card, which is marked for a moment and takes the focus (`[data-xhr-focus]`, configbox/xhrforms); the form is empty again; quotes and orders keep the old address | Full-width button |
| **Cancel** (changing only) | Loads the tab without the address | Normal link | The empty form | Same |
| **Use by default** | Makes the address the one offered first for invoices and deliveries; no question asked | Spinner on the button | "Address saved."; the card gets its default badges and loses the button | Same |
| **Remove** | Asks "Remove this address? Quotes and orders keep the address they were made with." | Spinner on the button | "The address was removed."; the card is gone and the list takes the focus | Same |
| Time zone select, **Save** | Saves the zone that dates and times in the shop, in e-mails and in documents are shown in | Spinner; "Please choose a time zone from the list." for a zone that is not on it | "Your time zone was saved."; "Now: %s" shows the time there | Same |
| **Your currency** select, **Save** (private customers) | Saves the currency quotes and orders are made in from now on | Spinner | "The currency was saved." | Same |

What the server refuses in the address form is marked under the field, as everywhere in the area (see
[the frame](#the-frame-on-every-tab)). Without the area's script **Add an address** loads the tab with
`act=new` and the browser jumps to the form.

## Saved carts

| | |
|---|---|
| **Address** | `customer-area/saved-carts`, in the partner area `partner-area/saved-carts`; German `gespeicherte-warenkoerbe`; `tab=savedcarts` |
| **Who sees it** | Whoever may save carts (**Enable Save Order**) or has one saved (`ConfigboxSavedCarts::isOffered()`). Everybody sees their own only, not their colleagues'. Not on Magento |
| **Templates** | `views/commerce2customer/tmpl/tab_savedcarts.php` and `views/commerce2partner/tmpl/tab_savedcarts.php`, both with the list `views/commerce2customer/tmpl/list_savedcarts.php` |
| **Root element** | `.commerce2-saved-carts` > `.commerce2-saved-cart` (`.is-asking` while it asks), with `.commerce2-saved-cart-lines`, `.commerce2-saved-cart-selections`, `.commerce2-saved-cart-more`, `.commerce2-saved-cart-total`, `.button-saved-cart-open`, `.button-saved-cart-remove` |
| **Scripts** | `assets/javascript/savedcarts.js` |
| **Requests** | POST to the tab: `act=open` (with `replace=1` once confirmed), `act=delete`, each with `saved_id` |
| **Data** | `ConfigboxSavedCarts::getTabData()`: `carts`, each with `savedAt`, `linesShown` (arrays of `title`, `quantity`, `selections`), `moreLines`, `total` (null without prices), `urlOpen`, `urlRemove` |
| **Texts** | `SAVED_CART_*` |

One entry per saved cart, newest first: "Saved on" with date and time, the products with their selections in one line (cut off
with an ellipsis), from the fifth product on three and "and 4 more", "Total when saved" where prices are shown.

| Control | What happens | Afterwards |
|---|---|---|
| **Open in cart** | With products in the cart the dialog "Replace the cart?" asks first (without JavaScript the entry itself does). The saved cart is copied into the cart, priced as of today | The cart. A product that can't be ordered any more is left out and named; where nothing is left, the list says so |
| **Remove** | Asks, then removes the saved cart | The list without it |

A saved cart can be opened as often as one likes; it stays as it was saved.

## Company

| | |
|---|---|
| **Address** | `customer-area/company`; `view=commerce2customer&tab=company`, with `member_party_id=<id>` (an administrator's **Edit** without the script). The company request page: `company-account-request`, `view=commerce2customerrequest` |
| **Who sees it** | Members of a company account; anybody else while the store offers company accounts (`ConfigboxCommerce2CustomerArea::isEnabled()`), or while their request waits or was declined |
| **View** | `commerce2customer` (`ConfigboxViewCommerce2customer`); the request page is the same view with `isRequestPage` set |
| **Templates** | `tab_company.php`, with `companyaccount.php` (the set-up form, the request form and the request's state; the request page uses it too), `company_change.php` (rendered three times, with `$this->changePart` set to `button`, `status` or `dialog` before each) and `currency_card.php` (members) |
| **Root element** | `.commerce2-customer-tab-company` and `.commerce2-company-state-<state>`. Without an account: `section.commerce2-customer-company-intro` (`ul.c2p-role-help`), `form.c2p-form.commerce2-company-create-form` or `form.c2p-form.commerce2-customer-request-form`, the states `.commerce2-customer-request-status` (`.commerce2-customer-request-pending`, `.commerce2-customer-request-rejected`). Members: `.c2p-columns` with `section.c2p-company-facts.commerce2-customer-company-profile` (`dl.c2p-facts`) and `.commerce2-customer-own-mandate`; `section.commerce2-company-members` > `table.c2p-table.cb-line-cards.commerce2-company-members-table` (**Edit** `a.button-commerce2-company-edit-member[data-form-modal]`); `form#commerce2-company-member-form.commerce2-company-member-form` (`.is-editing`); the change request `.commerce2-company-change-status`, `.modal.commerce2-company-change-dialog` > `form#commerce2-company-change-form` |
| **Scripts** | `configbox/xhrforms::initXhrForms`, `configbox/formmodal::initFormModals` (**Edit** opens the colleague's form in a dialog), `configbox/commerce2companychange::initCompanyChangeDialog` (**Edit company details**), `configbox/customerform::initAddressSelectsEach` (country and state of the request form), `configbox/formissues::initEach` |
| **Requests** | `controller=commerce2company`: `task=create` (set up the account), `saveMember`, `suspendMember`, `reactivateMember`, `removeMember`; the request form posts to `view=commerce2customer&tab=apply` (`ConfigboxControllerCommerce2customer::apply()`, from the tab and the request page); POST to the tab with `act=change-request`, `act=change-withdraw`, `act=currency` |
| **Data** | Without an account: `companyState`, `$this->request` (the `#__cbx_company_user` row of the request, from `ConfigboxCommerce2Partner::getEmployee()`), and the form from `prepareRequestForm()`: `sections`, `fieldsBySection` (each field `name`, `label`, `section`, `input`, `width`, `required`, from `ConfigboxCommerce2CustomerArea::getRequestFields()`), `values`, `fieldErrors`; for the set-up form `taxIdMode` (hidden, optional or required). Members: `$this->company` (the `#__cbx_company` row, `ConfigboxCommerce2Company::getCompanyForParty()`), `$this->mandate` (`ConfigboxCommerce2Mandate::getMandate()`: `perOrder`, `perMonth`, `orderedThisMonth`, `role` ...) and `isAdmin`, set in `prepareArea()` on every tab; from `prepareCompany()`: `$this->companyFacts` (label => value), `$this->members` (`ConfigboxCommerce2Mandate::getMembers()`: `#__cbx_party_relationship` rows plus `display_name` and `email`), keyed by the member's party id `memberAgentCounts`, `memberAgentHints`, `memberSystems` (`ConfigboxMachineAccess::getByServiceParty()`), `memberEditUrls`, `memberRemoveConfirms`; `editMember`, `currencyState`; `roles` (role => label) comes with the frame. The change request, from `prepareCompanyChange()`: `$this->changeRequest` (`ConfigboxCommerce2CompanyChange::project()`: `id`, `status`, `statusLabel`, `requestedAt`, `decidedAt`, `message`, `decisionNote`, `viaAgent`, `changes`), `mayRequestChange`, `changeSections`, `changeFieldsBySection`, `changeValues`, `countries`. As the Commerce API and webhooks give them: [company](../../technical/reference/webhooks/payload-company.md), [member](../../technical/reference/webhooks/payload-member.md), [account request](../../technical/reference/webhooks/payload-account-request.md). See [Data](#data) |
| **Texts** | `COMMERCE2_COMPANY_*`, `COMMERCE2_CUSTOMER_*` (the request and its state), `COMMERCE2_PARTNER_FIELD_*`, `COMMERCE2_PARTNER_SECTION_*`, `COMPANY_CHANGE_*`, `CURRENCY_CARD_*` |

The tab changes most with who is looking:

| Variant | Visitor | What the tab shows |
|---|---|---|
| `company-none-open` | Private customer, **Company accounts for direct customers** *Open to everyone* | "Set up a company account" and its form |
| `company-none-request` | Private customer, *On request* | "Company account" (what it is, the three roles), then "Request a company account" with the form |
| `company-pending` / `company-declined` | Has applied | "Your request is with us", or "We could not set up your company account" with the store's note and "Send a new request" |
| `company-member` | Buyer or approver | The company's facts, **What you may order** (role, limit per order and per month, what is used), the colleagues, and "Roles and limits are set by your company's administrator." |
| `company-admin` | Administrator | Also the currency, **Edit** / **Suspend** / **Remove** per colleague, **Add a colleague, or change what one may do**, and **Edit company details** |

![The Company tab for an administrator: "The company" (name, address, contact person, e-mail) with Edit company details; "What you may order" (role Administrator, no limit per order and per month); "Your company's currency" with a select and Save; "Accounts in this company" (name and e-mail, Role badge, Per order, Per month, AI agent, Edit, Suspend, Remove); and "Add a colleague, or change what one may do" (E-mail, Role, limits, May set up AI agents, Save).](img/customer-company-admin-1440.webp)

*The Company tab for an administrator · wide screen, 1440 px*

- **Accounts in this company**: name and e-mail, role, limit per order and per month (net), whether
  the person uses an AI agent, and the actions. A suspended person shows "Suspended"; the company's
  purchasing system shows as a row with a "System" badge.
- **Add a colleague**: the colleague's e-mail, Role (Buyer, Approver, Administrator), limits per
  order and per month, **May set up AI agents**. The three roles are explained under the form:
  "Buyer - orders up to the limit; above it an approver decides." and so on.
- **Edit company details** opens a large dialog. Nothing changes at once: the store checks the
  request first. While one waits: "Change requested on %s - waiting for review"; later "…was
  applied" or "…was declined".

![The Edit company details dialog over the dimmed page: an introduction ("Change what is not right any more… We check your request before anything changes"), Your company (name, website, e-mail, phone, VAT ID, registration number), Address, Who we talk to, a message, Cancel and Send the request.](img/customer-company-edit-1440.webp)

*The Edit company details dialog over the dimmed page · wide screen, 1440 px*

![The Company tab for a private customer while company accounts are on request: "Company account" explains the three roles, then "Request a company account" (Your company, Address, Who we talk to, What you need, Send request).](img/customer-company-request-1440.webp)

*The Company tab for a private customer while company accounts are on request · wide screen, 1440 px*

![The administrator's Company tab on a phone: blocks stacked, each colleague as a card.](img/customer-company-admin-390.webp)

*The administrator's Company tab · phone, 390 px wide*

The **company request page** for guests (`commerce2customerrequest`) is the same request form with an
introduction, the three steps "Send your request", "We get back to you", "Order as a company", and a
"Your account" block (names, e-mail, password twice, time zone, "Have an account already? Sign in").

![The company request page for guests: an introduction with the three steps, then the form with Your account and Your company.](img/company-request-1440.webp)

*The company request page for guests · wide screen, 1440 px*

### Interactions

Who sees which control follows the variant table above: a private customer gets the set-up or request
form, a member reads, an administrator changes.

| Control | What happens | Feedback | Afterwards | Phone |
|---|---|---|---|---|
| **Set up the account** (*Open to everyone*) | Creates the company account with the visitor as its administrator | Spinner; missing fields marked | "Your company account is set up. Add your colleagues below."; the tab now shows the administrator's variant | Full-width button |
| **Send request** (*On request*) | Sends the request for a company account | Spinner; missing fields marked | "Thank you. We have your request for a company account and get back to you by e-mail."; the tab shows "Your request is with us" | Same |
| **Send request** under "Send a new request" (declined) | Sends a new request | As **Send request** | As **Send request** | Same |
| **Edit** on a colleague's row | Opens the colleague's form "Change what %s may do" in a dialog over the tab | The link shows a spinner while the form loads; the first field takes the focus | See the dialog below | The dialog fills the screen below 576px |
| **Suspend** | Asks "Suspend %s? They are signed out and cannot sign in, and their API keys and AI agents stop working - until you reactivate the account. Nothing is deleted." | Spinner on the button | "Suspended. Your colleague cannot sign in until you reactivate the account."; the row shows "Suspended" and **Reactivate** | The table scrolls sideways |
| **Reactivate** | Asks "Reactivate %s? They can sign in again, and their API keys and AI agents work again." | Spinner | "Reactivated. Your colleague can sign in again." | Same |
| **Remove** | Asks "Take %s out of the company account?", then what moves to the administrator ("Their %s move to you and stay with the company. They still show who made them." or "They have no quotes or orders yet.") and "Their API keys and AI agent connections are switched off. Their shop login stays theirs, without access to the company." | Spinner | "Your colleague no longer belongs to the company account.", with "Their %s are yours now." when something moved; the row is gone | Same |
| **Manage** on the purchasing system's row | Loads the AI agents tab at its systems section | Normal link | [AI agents](#ai-agents), at "Connect your purchasing or ERP system" | Same |
| The AI agent count on the person's own row | Loads the AI agents tab | Normal link | [AI agents](#ai-agents) | Same |
| **Save** in "Add a colleague, or change what one may do" | Adds the colleague by the e-mail of their shop account, with role, limits and **May set up AI agents** | Spinner and "Saving..."; amounts and the e-mail checked as typed; "There is no shop account with the address %s. Your colleague registers in the shop first; then you can add them here." under the e-mail | "Saved."; the colleague is in the table | Full-width button |
| Currency select, **Save** (administrators) | Saves the company's currency | Spinner | "The currency was saved."; other members see the select greyed with "Only an administrator of your company account can change its currency." | Same |
| **Edit company details** | Opens the dialog "Edit company details" over the tab | The first field takes the focus | See the dialog below | A scrollable dialog with less padding below 560px |
| **Change the request** (while one waits) | Opens the same dialog; its message field holds the waiting request's message | "Sending another request replaces this one." at its top | See the dialog below | Same |
| **Withdraw** (while one waits) | Asks "Withdraw your change request?" | Spinner | "Your change request was withdrawn."; the status card is gone | Same |

**The colleague dialog** (from **Edit**) holds the same form as the tab, titled "Change what %s may
do". Clicking beside it does not close it; **Cancel**, the close button and Esc do, and the focus goes
back to the **Edit** link. **Save** checks and sends it as on the tab; what the server refuses is
marked in the dialog, which stays open. Once saved the dialog closes, the tab is replaced, "Saved."
shows at the foot of the window, and the focus lands on the same colleague's **Edit** link. Without
the area's script **Edit** loads the tab with the form filled in.

**The Edit company details dialog** has the sections Your company, Address and Who we talk to, and
"Message to the store" (optional). **Send the request** sends it; refusals are marked in the dialog,
which stays open. Sent, the dialog closes, the tab is replaced with the status card "Change requested
on %s - waiting for review", and "Your request was sent. We will let you know by e-mail once it is
decided." shows. **Cancel**, the close button, Esc and a click on the dimmed page close it without
sending. Only administrators have the button; for anybody else the server answers "Only an
administrator of your company account can request a change of the company details."

**The company request page** (for guests, `commerce2customerrequest`) works like the request form on
the tab, with the account fields added:

| Control | What happens | Feedback | Afterwards | Phone |
|---|---|---|---|---|
| **Sign in** ("Have an account already?") | Loads the sign-in page; after signing in the visitor comes back to this page | Normal link | [Sign-in](classic-quotes-and-account.md#sign-in) | Same |
| **Send request** | Makes the shop account and sends the request in one go | Spinner; missing or unequal fields marked ("The two passwords are not the same.") | The page loads again, the visitor now signed in, with "Thank you. We have your request for a company account and get back to you by e-mail." | Full-width button |

A signed-in visitor who already belongs to a company, or works for a sales partner, is sent on to
their area instead of seeing the request page. Where company accounts are *Open to everyone* the
page sends guests to sign in and then to the Company tab, where the account is set up at once.

## Agent activity

| | |
|---|---|
| **Address** | `customer-area/activity`; `view=commerce2customer&tab=activity`. A link about one agent adds `agents[]=<connection id>` |
| **Who sees it** | Everybody in the area, where the store's licence has the `ai` add-on (`ConfigboxLicense::ADDON_AI`, checked in `ConfigboxCommerce2CustomerArea::getTabs()`) |
| **View** | `accountagentactivity` (`ConfigboxViewAccountagentactivity`), inside the area's tab: `tab_activity.php` calls `ConfigboxViewAccountagentactivity::getPanelHtml(false)` |
| **Templates** | `views/commerce2customer/tmpl/tab_activity.php` (the card around it), `views/accountagentactivity/tmpl/default.php` (filters and list); the entries are printed by `ConfigboxAgentLogHelper::renderEntries()`, the **Show** and **Agents** menus by `renderShowMenu()` and `renderAgentsMenu()` |
| **Root element** | `.commerce2-customer-tab-activity`; `div.cb-card.c2p-card.commerce2-customer-agent-activity` > `div.cb-content.kenedo-view.view-accountagentactivity.cb-agentlog-account-view` > `.cb-agentlog.cb-agentlog-account[data-audience="customer"]` with `.cb-agentlog-filters`, `.cb-agentlog-chips`, `.cb-agentlog-count`, `.cb-agentlog-entries`, `.cb-agentlog-load-more` |
| **Scripts** | `configbox/agentActivity::initEach` (`assets/javascript/agentActivity.js`) |
| **Requests** | XHR `controller=accountagentactivity&task=entries&output_mode=view_only&format=raw` with the filters (`period`, `outcome`, `ledto`, the **Show**, **Notable only** and **Agents** choices), and `offset` and `after_day` for **Show earlier entries** |
| **Data** | The activity view's: `$this->rows` and `$this->total` (`ConfigboxAgentLogHelper::findForUser()`: rows of `#__cbx_agent_log` (old name `#__configbox_agent_log`), the signed-in customer's own only), `offset`, `filters`, `entriesHtml`, `showMenuHtml`, `agentsMenuHtml`, `outcomeChoices`, `connectionChoices` (connection key => name), `ledToText`, `dayFrom`, `dayTo`, `isFiltered`, `urlEntries`; all from its `prepareTemplateVars()` |
| **Texts** | `AGENTLOG_*` |

![The Agent activity tab with nothing in it yet: "What your AI assistants did in this store as you, the latest day on top. Only you see this list.", filters From–To, Show ("Everything except Configurator selections"), Notable only, How it ended, and the empty message.](img/customer-activity-1440.webp)

*The Agent activity tab with nothing in it yet · wide screen, 1440 px*

- Filters: date range, **Show** (by kind of action), **Notable only**, **How it ended** (Any,
  Refused or failed, Done, Waiting for approval, Refused, Failed), and **Agents** with more than one.
- Entries grouped by day, newest first, 50 at a time ("50 of 83 entries"): time, a mark for notable
  ones, what happened, links to the quote or order, **Details**. Refused and failed entries are
  marked in red. The [partner area's picture](partner-area.md#agent-activity) shows a full list.
- Empty: "Your assistants have not done anything yet. What they do in this store as you shows up
  here."

### Interactions

Every filter applies as soon as it changes: the list is fetched again in place, without a page load
and without a button. The address does not change, so Back leaves the tab.

| Control | What happens | Feedback | Afterwards | Phone |
|---|---|---|---|---|
| **From - to** (two date fields) | Filters once both days are set; with one set nothing happens yet | A small spinner ("Loading") beside the count | The entries of those days; a first day after the last one shows every day | Full width |
| **Show** | Opens a menu of checkboxes, grouped by kind of action, with **Select all** and **Only what changed something** | The button names the choice: "Everything", "Everything except %s", "3 of 5 kinds", "Nothing"; in the menu "Notable entries - orders, quotes, approvals, deletions and anything refused, failed or waiting - always show." | Each tick reloads the list; Esc closes the menu and puts the focus back on the button, as does a click elsewhere | Full width |
| **Notable only** (switch) | Shows only orders, quotes, approvals, deletions and what was refused, failed or waits | Spinner | The shorter list | Same |
| **How it ended** | A select: Any, Refused or failed, Done, Waiting for approval, Refused, Failed | Spinner | The list | Full width |
| **Agents** (with more than one agent) | A checkbox menu of the agents; with many, a field to find one | "All agents", "All except %s", "2 of 3 agents" | As **Show** | Full width |
| **Clear filters** (only while filtered) | Sets every filter back to its default | Spinner | The whole list; the button hides again | Same |
| The chip "What led to quote %s" and its × ("Remove this filter") | Removes the filter that came with the link | Spinner | The whole list | Same |
| **Details** on an entry | Unfolds the entry's facts in place, such as When, Kind of entry, How it ended and Took | `aria-expanded` on the button | Pressed again, it folds | Same |
| "Led to quote %s", "Led to order %s" | Loads the quote or order page | Normal link | [The quote](quote-and-order.md#the-quote) or [the order](quote-and-order.md#the-order) | Same |
| **Show earlier entries** | Adds the next 50 below | Spinner; the count reads "50 of 83 entries" | The longer list | Full-width button |

What **Show**, **Notable only** and **Agents** were set to is kept for the rest of the visit. When a
list cannot be fetched, "The entries could not be loaded. Please try again." shows in its place;
filters that leave nothing show "Nothing matches these filters." The list is announced politely
(`aria-live="polite"`) when it changes. **See what it did** on the [AI agents](#ai-agents) tab opens
this tab with that one agent ticked.

## AI agents

| | |
|---|---|
| **Address** | `customer-area/ai-agents`; `view=commerce2customer&tab=agents`. The jump cards add the section's id (`#agent-access-webhooks`, `#machine-access` ...) |
| **Who sees it** | Everybody in the area, unless the store closed the door to customers' assistants (`ConfigboxAgentAccess::isSwitchedOn()`) |
| **View** | `agentaccess` (`ConfigboxViewAgentaccess`), inside the area's tab: `tab_agents.php` sets `$embedded`, runs its `prepareTemplateVars()` and renders its template `content` |
| **Templates** | `views/agentaccess/tmpl/content.php`, with `systems.php` (purchasing and ERP systems) and `webhooks.php`, both loaded with `renderView()`: override each alone in `data/customization/templates/agentaccess/`; `default.php` is only the page of its own. The webhooks panel links to the developer reference (`.webhook-docs-link`, in the head, the secret box and the help fold), see [The webhook reference](webhook-reference.md) |
| **Root element** | `.commerce2-customer-tab-agents`; `div.c2p-agents.agent-access.agent-access-state-<state>[data-state]` with `section.c2p-status.agent-access-status`, the jump cards `.c2p-agent-jumps`, `section.c2p-agent-connections` (`.c2p-agent-connection.agent-access-connection`, `.c2p-agent-permission`, `.c2p-agent-limits`), `section.c2p-machine-access#machine-access`, `section.c2p-agent-api-keys`, `section.c2p-agent-webhooks#agent-access-webhooks`; folds `.c2p-agent-fold`. Inside the area the root also carries `.kenedo-embedded-view` and the agent view's own `data-view-id`, `data-init-calls-once`, `data-init-calls-each` (`KenedoView::getEmbeddedViewAttributes()`) |
| **Scripts** | `configbox/xhrforms::initXhrForms`, `configbox/storefrontarea::initSectionLinksEach` (the jump cards, `data-jump-to-section`), `configbox/formissues::initEach`: the agent view's own calls, which its root declares, so they run wherever the content is put in, also after a form replaced the tab |
| **Requests** | `controller=agentaccess`: `task=request`, `rename`, `savePermission`, `saveLimits`, `turnOff`, `issueKey`, `revokeKey`, `createWebhook`, `testWebhook`, `pauseWebhook`, `resumeWebhook`, `deleteWebhook`; `controller=machineaccess` (`ConfigboxMachineAccess::getTaskLink()`): `task=request`, `settings`, `secret`, `signin`, `revoke`, `check` |
| **Data** | The agent view's: `$this->state` (off, enabled, blocked, not_allowed, request, pending, rejected; `ConfigboxAgentAccess::getState()`), `request`, `reason`, `mcpUrl`, `$this->connections` (`ConfigboxAgentAccess::getConnections()`: rows of `ConfigboxApiActivityHelper::getConnectionsForCustomer()` plus `limit_order`, `limit_month`, `store_limit`, `may_order`), `$this->apiKeys` (`ConfigboxCustomerApiKeys::getKeysFor()`), `apiKeyPresets`, `apiKeyIssued` (shown once), `$this->webhooks` (`ConfigboxCustomerWebhooks::getFor()`, each with its `log`), `webhookEvents`, `webhookCreated`, `webhookDocsUrl` (the reference; empty while customer webhooks are off); plain objects and arrays, described in `src/Agents/Views/AgentAccessView.php`'s doc comments. `systems.php` reads its own data in the template (`ConfigboxMachineAccess::getContext()`, `getForContext()`). A system access as the Commerce API and webhooks give it: [machine access](../../technical/reference/webhooks/payload-machine-access.md) |
| **Texts** | `AGENT_*`, `API_*`, `MACHINE_*`, `CWH_*` (webhooks), `OAUTH_*` |

![The AI agents tab: a notice "Your account can use AI agents", four jump cards (Connect your AI agent, Connect your purchasing or ERP system, API keys, Webhooks), an explanation with what an agent can do (Find and configure, Prepare quotes, Order only if you allow it), "Connect your agent" with the address to copy, then the sections for a purchasing or ERP system, API keys and webhooks.](img/customer-ai-agents-1440.webp)

*The AI agents tab · wide screen, 1440 px*

A long page with jump cards at the top:

1. **The state**: "Your account can use AI agents", or a request form, or why not (switched off,
   blocked, not allowed for the account, denied by the company, request pending or declined).
2. **Connect your AI agent**: what an agent may do, the address to give it, "Or copy this and send it
   to your agent", **Copy**.
3. **Your connected agents**, once there are any: per agent its name, permission level (See products
   and prices, Configure products and fill the cart, Configure products and request quotes, Order -
   within the limits), limits per order and per month, **See what it did**, **Turn off**. The
   [partner area's picture](partner-area.md#ai-agents) shows connected agents.
4. **Connect your purchasing or ERP system** (**Set up a system**), **API keys** (**New API key**,
   "No API key yet."), **Webhooks** (**New webhook**, "No webhook yet."), each with a folded "How…"
   explanation.

### Interactions

The tab is one long page. Its forms work like every form in the area (spinner, then the tab is
replaced and the sentence shows at the foot of the window); the forms for a new system, key or webhook
are folded panels that open in place.

| Control | What happens | Feedback | Afterwards | Phone |
|---|---|---|---|---|
| A jump card (**Connect your AI agent**, **Connect your purchasing or ERP system**, **API keys**, **Webhooks**) | Scrolls to that section and sets its name in the address; a folded section opens | – | The section, below the sticky header | Cards stack |
| **Send request** (account not enabled) | Sends Which AI agent or software, What it should be able to do and "What do you want to use it for?" | Spinner; the purpose is required | "Thank you - we have your request and will write to you as soon as it is decided."; the tab shows the request as pending | Full-width button |
| **Copy** next to the address, or next to the text for the agent | Copies it | The button reads "Copied" for two seconds; the field selects itself when focused | – | Same |
| **Connect another agent** | Scrolls to "Connect another agent" | – | The address to copy | Same |
| **What they did** | Loads the Agent activity tab | Normal link | [Agent activity](#agent-activity), every agent | Same |
| **Rename** (open on its own for an agent without a name: "Give this agent a name") | Unfolds a name field and **Save name** | – | "Saved - the agent has its new name, in its activity too."; empty: "Please give the agent a name." | Same |
| **See what it did** | Loads the Agent activity tab for this one agent | Normal link | [Agent activity](#agent-activity), with only this agent ticked | Same |
| **Turn off** | Ends the connection at once; no question asked | Spinner | "That assistant can no longer use your account."; the agent shows "Turned off" | Same |
| "What it may do", a level, **Save** | Saves what the agent may do: see products and prices, fill the cart, request quotes, order within the limits; a level the account cannot give is greyed with the reason | Spinner | "Saved - the agent may do that from its next step on." | Same |
| "What it may order by itself", **Save limits** | Saves the largest single order and the total per calendar month; empty fields mean no limit | Spinner; "Please enter the largest single order as an amount above zero, or leave the field empty for no limit." | "Saved. An order above a limit waits in your account until you have approved it yourself.", or "Saved - this assistant has no limit of its own now." | Fields stack |
| **Set up a system** (or **Ask for an access for a system**) | Unfolds the form for a purchasing or ERP system; **Close** folds it | – | Sent: "The access is set up. Copy the secret now - it is shown only this once.", or "Thank you - we have your request and will write to you as soon as it is decided." | Same |
| **Create the secret**, **New secret**, **New API key**, **New PunchOut secret** | Asks first for a replacement, for example "Create a new API key? The old one stops working at once." | Spinner | The new value, shown once, with **Copy** | Same |
| **Check the setup** | Tries the system's access from the store | "Checking..." | A list of what works and what does not | Same |
| **End access** | Asks "End the access of %s? The system cannot sign in any more." | Spinner | "The access of %s has ended. The system cannot sign in any more." | Same |
| **New API key** | Unfolds the form: Name, Acts as, Presets (a custom preset shows the single permissions), Expires after (days), Only from these addresses; **Close** folds it | – | – | Same |
| **Create key** | Makes the key | Spinner; missing fields marked | "Your API key is ready. Copy it now - it is not shown again.", the key with **Copy** | Same |
| **Revoke** | Stops the key at once; no question asked | Spinner | "The key no longer works."; the key shows "Revoked" | Same |
| **New webhook** | Unfolds the form: Address of your receiver, Name, the events; **Close** folds it | – | – | Same |
| **Create webhook** | Sets the webhook up | Spinner; "Please enter a complete address that starts with https://." | "Your webhook is set up. Copy its signing secret now - it is not shown again.", the secret with **Copy** | Same |
| **Send test event** | Sends a test event to the receiver now | Spinner | "The test event arrived - your receiver answered %s." or "Your receiver did not take the test event - %s. It is in the delivery log." | Same |
| **Pause** / **Switch on again** | Holds the deliveries, or sends what waited | Spinner | "Paused. Events are kept for it and sent once you switch it on again." / "Switched on. What waited is sent with the next deliveries." | Same |
| **Delete** (webhook) | Asks "Delete this webhook? Nothing more is sent to it, and its delivery log goes too." | Spinner | "The webhook is deleted. Nothing more is sent to it." | Same |
| "Events it gets (%s)", "Delivery log (%s)", "More info", the "How…" folds | Unfold in place | – | – | Same |

Connecting an agent itself happens in the agent and on the store's consent page, not on this tab; the
tab shows the connection once it exists.

## Account

| | |
|---|---|
| **Address** | `customer-area/security`; `view=commerce2customer&tab=security`, with `prompt=1` for "Protect your account" and `return=` (base64url) for where **Not now** and **Continue** lead |
| **Who sees it** | Everybody in the area, where the platform offers account security (`ConfigboxAccountSecurity::isAvailable()`); every tab leads here while the store requires a second step that is not set up |
| **View** | `accountsecurity` (`ConfigboxViewAccountsecurity`), inside the area's tab: `tab_security.php` sets `$embedded`, runs its `prepareTemplateVars()` and renders its template `content` |
| **Templates** | `views/accountsecurity/tmpl/content.php`; `default.php` is only the page of its own |
| **Root element** | `.commerce2-customer-tab-security`; `div.cb-account-security[data-token][data-return]` (and the `data-msg-*` texts for the script) with the prompt `section.c2p-status.cb-account-security-prompt#account-security-prompt`, the badges `.cb-account-security-badge`, the lists `.cb-account-security-list` > `li.cb-account-security-item[data-factor-id]` (`.cb-account-security-app`, `.cb-account-security-passkey`), `.cb-account-security-app-setup`, `.cb-account-security-codes`, `.cb-account-security-password-form`. Inside the area the root also carries `.kenedo-embedded-view` and the security view's own init attributes (`KenedoView::getEmbeddedViewAttributes()`) |
| **Scripts** | `configbox/accountSecurity::initSection` (`assets/javascript/accountSecurity.js`), declared by the content's root |
| **Requests** | XHR to `controller=accountsecurity`: `task=startAuthenticator`, `confirmAuthenticator`, `createBackupCodes`, `removeFactor`, `renamePasskey`, `getPasskeyOptions`, `addPasskey`, `changePassword`, `dismissPrompt`; each carries the form token `cb_form_token` |
| **Data** | The security view's: `$this->factors` (`ConfigboxAccountSecurity::getFactors()`: the platform's sign-in factors as arrays), split into `apps`, `passkeys`, `backupCodes` and `otherFactors`; `supportsSecondFactor`, `supportsPasskeys`, `policy`, `promptMode`, `showPrompt`, `setupRequested`, `urlContinue`, `returnEncoded`, `formToken`; described in `src/Customer/Views/AccountSecurityView.php`'s doc comments |
| **Texts** | `ACCOUNT_SECURITY_*`, `LOGIN_*` (the second step and passkey messages) |

![The Account tab: the badge "Password only" with a hint; Authenticator app (Set up an authenticator app), Backup codes (only after an app is set up), Passkeys (a name field and Add a passkey), Password (current and new, Change password), a note for a lost phone, and at the end "Signed in as" with Log out.](img/customer-account-1440.webp)

*The Account tab · wide screen, 1440 px*

- Badges "Password only" or "Second step on"; "Protect your account" when the store requires a second
  step (then every tab leads here until it is set up), or after a staff reset; optional with "Not
  now".
- **Authenticator app**, **Backup codes** ("%d of 10 codes left"; shown once, with **Copy codes**
  and **I have saved them**), **Passkeys**, **Password**.
- The authenticator and passkey parts depend on the platform, so on some stores the tab is just
  Password.

### Interactions

This tab has its own script. Results show in a notice above the cards, scrolled into
view; after most changes the page loads again to show the new state. Buttons show "One moment..." or
"Checking..." while busy.

| Control | What happens | Feedback | Afterwards | Phone |
|---|---|---|---|---|
| **Not now** (on "Protect your account", only when the second step is optional) | Puts the prompt aside for now | "One moment..." | The page the visitor was on before, or the first area they have | Same |
| **Set up an authenticator app** (later **Add another app**) | Shows a QR code, the key ("Cannot scan? Type in this key instead:"), the code field and an optional name | The code field takes the focus | The set-up form | Same |
| **Turn on** | Checks the six-digit code | "Checking..."; "That code is not right. Check that the time on your phone is correct and enter the code that is shown now.", "Please enter the six digits your app shows.", "Too many tries. Please wait a few minutes and start again." | The first app: "Your authenticator app is set up. From now on you confirm each sign-in with a code from it." and the backup codes; another app: the page loads again | Same |
| **Cancel** (app set-up) | Folds the set-up away | – | "Set up an authenticator app" again | Same |
| **Copy codes** | Copies the backup codes | Reads "Copied" | – | Same |
| **I have saved them** | Loads the page again; the codes are not shown again | Page load | "%d of 10 codes left" | Same |
| **Make new backup codes** | Asks "Make new backup codes? Your current backup codes stop working." | "One moment..." | The new codes, shown once, with **Copy codes** and **I have saved them** | Same |
| **Remove** (an app or a passkey) | Asks "Remove this? You can no longer use it to sign in." | "One moment..." | The page loads again; the last required one stays: "Your account needs a second step. Add another authenticator app or passkey before you remove this one." | Same |
| **Rename** (passkey) | Asks for the name in the browser's own prompt, "New name for this passkey" | – | The new name in place; empty: "Please enter a name." A name that is a platform's untranslated language key is replaced by the default name | Same |
| **Add a passkey** | Asks the browser or phone to make a passkey | "Waiting for your passkey..." | The page loads again with the passkey listed - without a name as "Passkey added on <date>" (`ACCOUNT_SECURITY_PASSKEY_DEFAULT_NAME`, the date in the reader's format, `ConfigboxAccountSecurity::getDefaultPasskeyName()`); a name the platform stored as a language key it never translated (Joomla's passkey plugin did that for an unnamed one) is shown the same way; "The passkey was not used. You can try again." when cancelled; "This browser cannot make passkeys. Try another browser or your phone." | Same |
| **Change password** | Checks the current password and saves the new one | "One moment..."; "Your current password is not right." with the field marked | "Your password is changed."; the fields are emptied, no page load | Same |
| **Continue** (after "Your account is protected") | Leaves for the page the visitor was going to, or the first area they have | Normal link | That page | Same |

**When the store requires a second step** and it is not set up, every other tab of the area sends the
visitor here (`tab=security&prompt=1`). "Protect your account" then has no **Not now**, and putting it
aside is refused with "Your account needs a second step before you can continue." Once an app or a
passkey is set up, the page shows "Your account is protected" with **Continue**.

## How it connects

| Direction | Screen | When |
|---|---|---|
| From | [Sign-in](classic-quotes-and-account.md#sign-in) | After signing in, as the first area the person has; the signed-in account page links it as "Customer area" |
| From | [The quote](quote-and-order.md#the-quote) and [the order](quote-and-order.md#the-order), the back link ("To your orders" on the order) | The document was opened from the area |
| From | [Approvals](more-commerce-pages.md#approvals) | Its link back to the customer area |
| From | E-mails: "Your company account at %s is ready", and the answer to a change of company details | Their links, "Your customer area:" and "Your company details are on the Company tab of your customer area:" |
| From | [The invitation page](partner-area.md#the-invitation-page) | A colleague invited into a direct customer's company lands on the Company tab after accepting |
| To | [The quote](quote-and-order.md#the-quote) | A quote number, **View**, **Look at it and decide**, "Led to quote %s" |
| To | [The order](quote-and-order.md#the-order) | An order number, **View**, "Led to order %s" |
| To | The quote or order PDF (new browser tab) | **PDF** |
| To | [Approvals](more-commerce-pages.md#approvals) | **All approvals that wait for you, on one page** |
| To | [Product list](product-list.md) | **Configure a product**, also under "No quotes yet" and "No orders yet" |
| To | [Sign-in](classic-quotes-and-account.md#sign-in) | A guest, or a session that ended; **Sign in** on the company request page |
| To | [Sales partner area](partner-area.md) | A person who works for a sales partner opens the customer area or the company request page |
| To | [Not available](more-commerce-pages.md#not-available) | Commerce is off: that page shows instead of the area |
| To | The store's home page | **Log out** |

<!-- FLOWS: generated by docs/internal/tools/storefront_flows.py -->
**In these flows:** [Buying as a team, with limits and approval](flows.md#buying-as-a-team-with-limits-and-approval) · [Purchasing systems and AI assistants](flows.md#purchasing-systems-and-ai-assistants) · [Accounts: classic and Commerce](flows.md#accounts-classic-and-commerce)
<!-- /FLOWS -->

## States and messages

| State | What the customer sees |
|---|---|
| No quotes | "No quotes yet. Configure a product, put it in the cart and ask for a quote there - it then shows here, with its PDF." and a button |
| No orders | "No orders yet. Accept a quote, or order from the cart - your orders then show here." |
| Nothing matches | "No quote matches your search." / "No order matches your search." with **Show all** |
| No approvals | "Nothing is waiting. An order above somebody's limit shows up here, and an approver decides on it." |
| No addresses | "No addresses yet. Add the first one below…" |
| Form errors | "One field needs your attention - it is marked below." / "%s fields need your attention…" |
| Saving | A spinner on the button; removals ask first |
| Two-factor required | Every tab leads to Account until it is set up |
| Unavailable | "This area is not available in this store", "This store does not set up company accounts", or "The partner area is not available right now…", with **See our products** or **Go to the home page** |

## Phone and tablet

- From 768px to 899px the area's title is smaller, so that the company name beside it fits.
- The tab row becomes one button with a list (see the frame); below 768px the head folds into it
  (Log out last in the list, **Configure a product** first on the Overview).
- **Below 860px** two-column blocks become one; tiles go to two per row.
- **Below 576px** list tables become one card per row with labels; the Quotes and Orders filters fold
  behind one **Filter** button and **Show more** is full width; fields go full width;
  the colleague dialog (**Edit**) fills the screen. The **Edit company details** dialog stays a
  scrollable dialog, with less padding below 560px. The colleagues table becomes cards too.
- Wide tables scroll sideways with shadows at their edges; buttons on touch screens are at least
  44px; fields use 16px text on phones, so the browser does not zoom.

## Data

What the templates have to show, where it comes from, and its shape. Every template of the area
reads from `$this`, the view object; `src/Customer/Views/Commerce2CustomerView.php` declares each property
with a doc comment, so that file is the list of what a template can use. `prepareArea()` fills only
what the open tab shows, except for members: `pending`, `company` and `mandate` are there on every tab. This section covers the frame, the request page and the Not available page;
what each tab adds is in the **Data** row of its block ([Overview](#overview), [Quotes](#quotes),
[Orders](#orders), [Approvals](#approvals), [Addresses](#addresses), [Company](#company)). The
[Agent activity](#agent-activity), [AI agents](#ai-agents) and [Account](#account) tabs are views of
their own (`ConfigboxViewAccountagentactivity`, `ConfigboxViewAgentaccess`,
`ConfigboxViewAccountsecurity`); their templates read from that view's `$this`, not from the area's.

### Data: the frame

| On `$this` | What it holds | Comes from | Shape |
|---|---|---|---|
| `tabs`, `tabUrls`, `tabCounts` | The tabs this person has (label, address), and the number on Approvals | `ConfigboxCommerce2CustomerArea::getTabs()`, less Approvals for non-members and Company where the store offers no company accounts (`prepareArea()`) | Arrays keyed by the tab's name (`overview`, `quotes` ... `security`) |
| `membership` | The person's place in a company: the company's party, the role, the limits per order and per month, the company's name | `ConfigboxCommerce2Mandate::getMembership()` | A `#__cbx_party_relationship` row plus `company_name`; `null` for a private customer |
| `state`, `tab`, `companyState`, `onRequest`, `isAdmin`, `showsNet` | Which page and tab this is (they make the root element's state classes), where the person stands with a company account (`none`, `pending`, `rejected`, `member`), whether accounts are asked for, whether they administer it, net or gross totals | the view class, `ConfigboxCommerce2CustomerArea::getStateForParty()`, `::isOnRequest()` | Strings and booleans |
| `partyId`, `personName` | The acting person's party and name. 0 for somebody who has not done anything here yet: the page only reads, the first action makes the party | `ConfigboxCommerce2Party::getCurrentPartyId()`, `#__cbx_party`, the account's name without a party | Integer, string |
| `roles` | The company roles' names | `ConfigboxCommerce2Mandate::getRoles()` | Role => label |
| `company`, `mandate` | Members only: the company, and what this person may order now | `ConfigboxCommerce2Company::getCompanyForParty()`, `ConfigboxCommerce2Mandate::getMandate()` | A `#__cbx_company` row; an array (`perOrder`, `perMonth`, `orderedThisMonth`, `role` ...) |
| `currency`, `currencyTab` | The store's base currency code; the tab that holds the currency card (`company` for members, else `addresses`) | `ConfigboxCurrencyHelper::getBaseCurrency()`, `prepareArea()` | Strings |
| `url…` (`urlArea`, `urlProducts`, `urlCart`, `urlLogin`, `urlApply`, `urlRequestPage`, `urlCreateCompany`, `urlSaveMember`, …) | The addresses of the links and forms | the view class (`KLink::getRoute()`, `ConfigboxCommerce2CustomerArea::getAreaLink()`) | Strings; `urlProducts` is `''` when the store chose no product list |

### Data: the company request page

The request page (`commerce2customerrequest`) is the same view with `isRequestPage` set by
`ConfigboxControllerCommerce2customerrequest`; `state` is `visitor` (signed out, accounts on request),
`request` (signed in) or `signed_out`.

| On `$this` | What it holds | Comes from | Shape |
|---|---|---|---|
| `isRequestPage`, `pageLink` | That this is the request page; where signing in leads back to | the controller | Boolean, string |
| `accountValues` | What a visitor typed for the account they ask for (names, e-mail, time zone; never the password) | the session after a refused send | Field name => string |
| `sections`, `fieldsBySection`, `values`, `fieldErrors`, `requestHasStates` | The request form: its sections, its fields per section, their values (what was typed, else what a declined request said), what the server refused | `prepareRequestForm()`, `ConfigboxCommerce2CustomerArea::getRequestFields()` and `::getRequestSections()` | Arrays; each field `name`, `label`, `section`, `input`, `width`, `required` |
| `request` | The person's request for a company account | `ConfigboxCommerce2CustomerArea::getRequest()` | A `#__cbx_company_user` row with `info`, `display_name`, `email`; `null` when there is none |

### Data: Not available

`ConfigboxViewCommerce2Unavailable` (`src/Sales/Views/Commerce2UnavailableView.php`) has `area` (`customer`
or `partner`), `reason` (`commerce_off`, `partners_off`, `partners_unavailable`, `customers_off`),
`message`, `urlContinue` (the product list, else the home page) and `labelContinue`; all strings,
set in its `prepareTemplateVars()`.

### Data: the records behind it

Quotes, orders, companies, addresses, parties and their relationships are property-driven models:
`ConfigboxModelQuote`, `ConfigboxModelSalesOrder`, `ConfigboxModelCompany`, `ConfigboxModelAddress`,
`ConfigboxModelParty` and `ConfigboxModelPartyRelationship` (see
[KenedoModel](../../technical/com_configbox_kenedo_model.md)). Their generated shapes are
`generated/records/read/quote.php`, `sales-order.php`, `company.php`, `address.php`, `party.php` and
`party-relationship.php`, with the API schemas next to them in `generated/schemas/read/` (see
[Type generation](../../technical/com_configbox_type_generation.md) and the
[Entity API](../../technical/com_configbox_entity_api.md)). The area does not load them through the
models' `getRecord()` or `getRecords()`: the view and the helpers above read the tables with SQL. So
`$this->quotes`, `$this->orders`, `$this->pending`, `$this->company`, `$this->members` and
`$this->membership` are plain row objects. Their stock columns are the ones the generated shapes
list, values are not cast, and they carry extra keys (`author_name`, `is_own`, `prices_released`,
`may_decide`, `company_name` ...). The addresses are arrays made from `#__cbx_address` rows. A field
a store added through `model_property_customization/` is in the records `getRecord()` and
`getRecords()` give (and, once the store re-runs `configbox:generate-types`, in its generated shapes);
to show one here, load it with the model in your view class.

The same data as a customer's AI agent reads it: [`cbx_shop_list_quotes`](../../technical/reference/storefront-mcp/cbx_shop_list_quotes.md),
[`cbx_shop_list_orders`](../../technical/reference/storefront-mcp/cbx_shop_list_orders.md),
[`cbx_shop_list_approvals`](../../technical/reference/storefront-mcp/cbx_shop_list_approvals.md),
[`cbx_shop_list_addresses`](../../technical/reference/storefront-mcp/cbx_shop_list_addresses.md),
[`cbx_shop_request_company_account`](../../technical/reference/storefront-mcp/cbx_shop_request_company_account.md).
A quote and an order as the Commerce API and webhooks give them: [quote](../../technical/reference/webhooks/payload-quote.md),
[order](../../technical/reference/webhooks/payload-order.md).

To give a template more to show, override the view class or the model as
[Controllers & models](../com_configbox_overriding_controllers_and_models.md) describes, and read the
added value from `$this` in your template override.

## Parts and what they read

Every file in `views/commerce2customer/tmpl/` is a part of its own. The view loads each one with
`$this->renderView('<part>')` (the partner area with `$this->renderPartOf('commerce2customer', '<part>')`),
so a copy in `data/customization/templates/commerce2customer/<part>.php` replaces that part alone and the
others stay core's. A copied `default.php` still finds every tab, and a copied tab still finds the lists.

A part reads only from `$this`, the view object. What one part hands to the next is a property it sets
right before rendering it (`listTab`, `listStatuses`, `emptyClass`, `emptyText`, `changePart`), so an
override that renders a part sets the same properties first. How parts are found, and the helpers for parts
of another view: [Overriding views and templates](../com_configbox_overriding_views_and_templates.md#25-parts-overriding-one-piece-of-a-screen).

| Part | What it prints | Reads from `$this` | Loads |
|---|---|---|---|
| `default.php` | The frame: the head, the tab row, the open tab. Without the area, the request page's introduction and steps, or the sign-in note | `state`, `companyState`, `tab`, `tabs`, `tabUrls`, `tabCounts`, `urlLogin` | `portal_head`, `companyaccount` (request page), `tab_<tab>`, `signed_in`; the tab row through `ConfigboxStorefrontCommerceHelper::renderAreaTabs()` |
| `portal_head.php` | The head: title, company or person, "Company account requested", **Configure a product**. `.c2p-portal-head-folds` folds it away below 768px | `membership`, `companyState`, `personName`, `urlProducts` | – |
| `tab_overview.php` | On a phone **Configure a product** (`.c2p-phone-action`), the tiles, Latest quotes, Latest orders | `urlProducts`, `stats`, `membership`, `companyState`, `onRequest`, `tabUrls`, `quotes`, `orders` | `currency_tile`, `list_quotes`, `list_orders`, `list_empty` |
| `tab_quotes.php` | The Quotes tab | `filters`, `quotes`, `quoteStatusLabels`, `tabUrls` | `list_filters` (after setting `listTab` = `quotes` and `listStatuses`), `list_quotes`, `list_paging`, `list_empty` (after setting `emptyClass`, `emptyText`) |
| `tab_orders.php` | The Orders tab | `filters`, `orders`, `orderStatusLabels`, `tabUrls` | As `tab_quotes.php`, with `list_orders` |
| `tab_approvals.php` | The Approvals tab | `pending`, `quoteUrls` | – |
| `tab_addresses.php` | The address book and its form | `addresses`, `companyAddresses`, `addressForm`, `addressFieldModes`, `editAddress`, `showAddressForm`, `addressRemoved`, `savedAddressId`, `savedAddressIsNew`, `tabUrls`, `urlAddAddress`, `urlAddressReturn`, `urlSaveAddress` | `timezone_card`, `currency_card`; the place fields through `ConfigboxStorefrontCommerceHelper::renderAddressPlaceFields()` |
| `tab_company.php` | The Company tab: without an account the introduction; for members the company, What you may order, the people and the colleague form | `membership`, `roles`, `companyFacts`, `mayRequestChange`, `mandate`, `currency`, `isAdmin`, `members`, `memberAgentCounts`, `memberAgentHints`, `memberSystems`, `memberEditUrls`, `memberRemoveConfirms`, `editMember`, `partyId`, `agentStoreHint`, `urlOwnAgents`, `urlSystems`, `urlSaveMember`, `urlSuspendMember`, `urlReactivateMember`, `urlRemoveMember` | `companyaccount` (without an account), `company_change` three times (with `changePart` = `button`, `status`, `dialog`), `currency_card` |
| `tab_activity.php` | The card around Agent activity | – | `ConfigboxViewAccountagentactivity::getPanelHtml(false)` |
| `tab_agents.php` | The AI agents tab | – | The view `agentaccess`: sets its `embedded`, runs its `prepareTemplateVars()` and renders its part `content` |
| `tab_security.php` | The Account tab | – | The view `accountsecurity`, the same way |
| `list_quotes.php` | The table of quotes (Overview and Quotes); rows `tr#commerce2-quote-row-<id>` | `quotes`, `quoteUrls`, `quotePdfUrls`, `partyId`, `showsNet`, `listTotalLabel`, `listShowAuthor` | – |
| `list_orders.php` | The table of orders (Overview and Orders); rows `tr#commerce2-order-row-<id>` | `orders`, `orderUrls`, `orderPdfUrls`, `hostOrderRefs`, `hostCharges`, `orderStatusLabels`, `partyId`, `showsNet`, `listTotalLabel`, `listShowAuthor` | – |
| `list_filters.php` | The search and status bar, and the phone's **Filter** button | `listTab`, `listStatuses`, `filters`, `tabUrls`, `membership` (which search hint) | – |
| `list_paging.php` | "Showing %s of %s" and **Show more**; shared with the partner area | `paging` (`total`, `shown`, `urlMore`) | – |
| `list_empty.php` | An empty list's sentence and **Configure a product** | `emptyClass`, `emptyText`, `urlProducts` | – |
| `companyaccount.php` | Setting up or asking for a company account, and the request's state (the Company tab and the request page) | `state`, `companyState`, `onRequest`, `request`, `requestHasStates`, `sections`, `fieldsBySection`, `values`, `fieldErrors`, `accountValues`, `isRequestPage`, `taxIdMode`, `urlApply`, `urlCreateCompany`, `urlLogin` | – |
| `company_change.php` | **Edit company details**: the button, the request's state or the dialog, as `changePart` says; shared with the partner area | `changePart`, `changeRequest`, `changeSections`, `changeFieldsBySection`, `changeValues`, `countries`, `mayRequestChange`, `urlRequestChange`, `urlWithdrawChange` | – |
| `currency_card.php` | "Your currency" or "Your company's currency"; shared | `currencyState`, `urlSaveCurrency` | – |
| `currency_tile.php` | The Preferred currency tile; shared | `currencyTile`, `urlCurrencyCard` | – |
| `signed_in.php` | "Signed in as" with Log out, at the end of the Account tab; shared | – (`ConfigboxUserHelper::getSignedInBarHtml()`) | – |
| `timezone_card.php` | "Your time zone"; shared | `ownTimeZone`, `urlSaveTimeZone` | – |

`default.xml` beside them is the menu item's definition, not a part.

**Shared with the partner area.** `company_change.php`, `currency_card.php`, `currency_tile.php`,
`timezone_card.php`, `signed_in.php` and `list_paging.php` have one home, here. The [partner area](partner-area.md#parts-and-what-they-read)
renders them with `$this->renderPartOf('commerce2customer', '<part>')`, so `$this` in them is the partner
view then. One override in `data/customization/templates/commerce2customer/` changes both areas; it may read
only what both views set (the properties in the table).

**Not loaded by a view.** The tab row `tabs.php` and the address fields `address_place.php` live in
`views/commerce2partner/tmpl/`, and both areas use them. `ConfigboxStorefrontCommerceHelper::renderAreaTabs()`
and `renderAddressPlaceFields()` include them through `KenedoView::findPartPath()`, so a copy in
`data/customization/templates/commerce2partner/` is used in both areas. They read the helper's local
variables, not `$this`: `tabs.php` reads `$tabs`, `$urls`, `$active`, `$counts`, `$label` and `$id` (and puts Log out's texts and address from `ConfigboxUserHelper::getSignOutTarget()` on the `nav` as `data-sign-out-*`, for the phone's list),
`address_place.php` reads `$place`, `$postalCode`, `$city` and `$modes`. The fields a store added to the address
([A field on the address](../com_configbox_extending_stock_models.md#45-a-field-on-the-address-the-commerce-checkout-and-the-areas))
are `views/commerce2customer/tmpl/address_store_fields.php`, included by `ConfigboxAddressStoreFields::renderFields()` in
the address forms of both areas and of the Commerce checkout; it reads `$storeFields`, `$form`, `$prefix` and `$isCheckout`.

**A tab of the store's own.** `default.php` renders `tab_<name>.php` for the open tab, and the tab row
lists what `ConfigboxCommerce2CustomerArea::getTabs()` returns. To add a tab, override that class as
[Overriding controllers and models](../com_configbox_overriding_controllers_and_models.md) describes, and put
`tab_<name>.php` in `data/customization/templates/commerce2customer/`.

## Technical details

Where a coding agent looks:

- Change the markup: [Overriding views and templates](../com_configbox_overriding_views_and_templates.md), with the parts in [Parts and what they read](#parts-and-what-they-read) and the table below.
- Restyle: [the design guide](../com_configbox_storefront_design.md) for tokens and component classes, [Assets and AMD](../com_configbox_assets_and_amd.md) for `custom.css` (the area's own `c2p-*` classes live in `commerce2-partner.css`).
- Add behaviour: [Assets and AMD](../com_configbox_assets_and_amd.md) for your own modules and `cbViewInjected` (fired after every form replaces the tab); server-side reactions in [Events and observers](../com_configbox_events_and_observers.md).
- Change a text: [Language overrides](../com_configbox_language_overrides.md), with the texts quoted above.
- Change what a request does: [Overriding controllers and models](../com_configbox_overriding_controllers_and_models.md) (controllers `commerce2customer`, `commerce2customerrequest`, `commerce2company`, `agentaccess`, `machineaccess`, `accountsecurity`, `accountagentactivity`).
- The AI agents, Agent activity and Account tabs: [Agent access and order approval](../../technical/com_configbox_agent_access_and_order_approval.md), [the storefront MCP server](../../technical/com_configbox_storefront_mcp.md), [Machine access](../../technical/com_configbox_machine_access.md), [API tokens and scopes](../../technical/com_configbox_api_tokens_and_scopes.md), [Customer webhooks](../../technical/com_configbox_customer_webhooks.md), [the agent activity log](../../technical/com_configbox_agent_activity_log.md), [Account security](../../technical/com_configbox_account_security.md).
- What the screen is for: [US-6a.7 to US-6a.10](../../functional/com_configbox_user_stories.md#epic-6a--sales-partners-and-company-accounts-commerce) and [US-7.4](../../functional/com_configbox_user_stories.md#epic-7--account--profile); what decides its variants: [who the visitor is](../../functional/com_configbox_storefront_screens.md#13-who-the-visitor-is) and [the screens](../../functional/com_configbox_storefront_screens.md#4-the-screens).

| Tab (`tab=`) | Template in `views/commerce2customer/tmpl/` | Brings in |
|---|---|---|
| Overview (default) | `tab_overview.php` | `list_quotes.php`, `list_orders.php`, `list_empty.php`, `currency_tile.php` |
| Quotes, Orders | `tab_quotes.php`, `tab_orders.php` | `list_filters.php`, `list_quotes.php` or `list_orders.php`, `list_paging.php`, `list_empty.php` |
| Approvals | `tab_approvals.php` | |
| Addresses | `tab_addresses.php` | `timezone_card.php`, `currency_card.php` |
| Company | `tab_company.php` | `companyaccount.php`, `company_change.php` (three times), `currency_card.php` |
| Agent activity (`activity`) | `tab_activity.php` | `ConfigboxViewAccountagentactivity::getPanelHtml()` |
| AI agents (`agents`) | `tab_agents.php` | `agentaccess` view, template `content` |
| Account (`security`) | `tab_security.php` | `accountsecurity` view, template `content` |

- The AI agents and Account tabs render the `agentaccess` and `accountsecurity` views with their `content` template (`agentaccess/content.php` brings in `systems.php` and `webhooks.php` with `renderView()`). Embedded, the content's root carries `.kenedo-embedded-view` with the embedded view's own init calls (`KenedoView::getEmbeddedViewAttributes()`); `configbox/main` runs them like a view's, and `cbx:view-ready` fires for it with that view's name. The tab row of both areas is `views/commerce2partner/tmpl/tabs.php`, found through `KenedoView::findPartPath()`.
- **Show more.** Quotes and Orders show `ConfigboxViewCommerce2customer::PAGE_SIZE` (25) rows, newest first; `ConfigboxStorefrontCommerceHelper::getShowCount()` reads `show` (an older `page=N` gives N × 25; at most 1000), the view reads one row more to know whether there are more, and `makePaging($total, $shown, $urlMore)` fills `$this->paging`. `urlMore` ends in `#commerce2-quote-row-<id>` / `#commerce2-order-row-<id>`, the first row it adds. For a template written for the earlier pages, `makePaging()` keeps the keys `page`, `pages`, `from`, `to`, `urlPrevious` and `urlNext` filled (`pages` is 1, `urlNext` is `urlMore`).
- `configbox/storefrontarea::initListMoreEach` listens on the document for a click on `.commerce2-partner-view .c2p-list-more-btn`. It fetches the link with `output_mode=view_only`, appends the rows of the answer's `table[data-list]` whose `id` is not on the page yet, replaces `.c2p-list-more`, writes the count into `.c2p-list-more-status` and sets the address with `history.replaceState()`. Then it fires `cbx:list-rows-added` on `window` (`detail.table`: the table, `detail.firstRow`: the first new row, or `null`) and the jQuery event `cbViewInjected` on the document. A store's script that sets something up per row listens for either. A failed fetch opens the longer list as a page. An override of `list_quotes.php` / `list_orders.php` keeps `table[data-list]` and the row ids; one of `list_paging.php` keeps `.c2p-list-more`, `.c2p-list-more-btn`, `.c2p-list-count` and `.c2p-list-more-status`.
- `configbox/storefrontarea::initFilterFoldEach` gives each `form.c2p-filters` that has a `.c2p-filter-toggle` the class `.has-fold`; below 576px `commerce2-partner.css` then hides `.c2p-filters-fields` until the form has `.is-open`, and the button's `aria-expanded` follows. An override of `list_filters.php` keeps the button as a direct child of the form and the fields inside `.c2p-filters-fields`.
- Init calls, once: `configbox/customerform::initCustomerForm`, `configbox/signout::initSignOut`, `configbox/xhrforms::initXhrForms`, `configbox/formmodal::initFormModals`, `configbox/accountSecurity::initSection`, `configbox/commerce2companychange::initCompanyChangeDialog`; each: `configbox/customerform::initAddressSelectsEach`, `configbox/storefrontarea::initFilterSelectsEach`, `::initFilterFoldEach`, `::initListMoreEach`, `::initFormJumpEach`, `::initTabsEach`, `::initSectionLinksEach`, `configbox/formissues::initEach`.
- `controller=commerce2company` tasks: `create`, `saveMember`, `removeMember`, `suspendMember`, `reactivateMember`.
- Every form that changes something carries `data-xhr-form` and is sent by `configbox/xhrforms` without a page load; the answer replaces the view and fires `cbViewInjected`.
- The company request page (`commerce2customerrequest`) has no view class: `controller=commerce2customerrequest` renders the `commerce2customer` view with `isRequestPage` set (the form is `companyaccount.php`) under its own address. `commerce2unavailable` adds `.commerce2-unavailable-<area>` and `.commerce2-unavailable-reason-<reason>`.

The override paths per platform are in [Overriding views and templates](../com_configbox_overriding_views_and_templates.md); scripts in [Assets and AMD](../com_configbox_assets_and_amd.md).

## Settings that change it

| Setting | Where | Effect |
|---|---|---|
| **Turn on direct customers**, **Company accounts for direct customers** | Settings › Direct customers | The Company tab's state and the request page |
| **Product List for continue shopping**, else **Product list for the button Configure a product** | Settings | **Configure a product**; hidden with neither |
| More than one currency | Settings › Currencies | The currency tile and card |
| **Customer fields**, Account column | Settings › Customer fields | Address and company fields |
| A person's role and limits | Company tab (administrator) | Approvals tab, What you may order, orders that wait |
| **Let customers connect their own AI assistant**, AI agents per account kind | Settings › Customers' AI Assistants | AI agents and Agent activity tabs |
| **Customers and sales partners may set up webhooks**, **Webhooks per person** | Settings | Webhooks |
| Sign-in security policy per account kind | Settings › Sign-in security | Account tab, two-factor first |

## Easy to overlook

- Members see "Net total"; private customers see "Total".
- Only Approvals shows a count on its tab, and on the phone's tab button.
- A quote can carry two badges at once ("Open" and "Waits for approval").
- Long company names wrap anywhere; badges never wrap.
- The AI agents tab is a long page: design its jump links and the repeated agent blocks.
- Flows: [Buying as a team](flows.md#buying-as-a-team-with-limits-and-approval),
  [Purchasing systems and AI assistants](flows.md#purchasing-systems-and-ai-assistants),
  [Accounts](flows.md#accounts-classic-and-commerce).
