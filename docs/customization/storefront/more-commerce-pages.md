---
description: "Further Commerce storefront pages for designers: pricing quotes, the approvals page, the dealer locator with its map and contact dialog, and the not-available page; their parts, states, messages, phone layout and settings."
---

# Pricing, approvals, dealer locator

Pages for people who decide (pricing quotes, approving requests) and for visitors looking for a
dealer. US-6a.5, US-6a.8.

| | |
|---|---|
| **Views** | `quotepricing` (list, and `layout=quote` for one quote), `approvals`, `partnerlocator`, `commerce2unavailable` |
| **Reached from** | Pricing: its menu item, the request e-mail's button, the [approvals page](#approvals). Approvals: its menu item, the [customer area](customer-area.md#approvals)'s Approvals tab, the e-mails to approvers. Dealer locator: its menu item or any link of the host's. Not available: any Commerce page whose feature is off. See [how it connects](#how-it-connects) |
| **Leads to** | From pricing and approvals: [one quote to price](#pricing-quotes), the buyer's [quote page](quote-and-order.md#the-quote), the back office (new tab), the [customer area](customer-area.md#overview). From the locator: directions, a partner's phone and website (all outside the shop). From not available: the [product list](product-list.md) or the home page |
| **Exists when** | Commerce is on. Pricing: for people in **People who price quotes**, or a regional sales manager allowed to release prices. Approvals: for anybody who may decide something. Dealer locator: **Turn on sales partners** and **Turn on the dealer locator**. |
| **Look** | Pricing, approvals and the not-available page: storefront design (`storefront.css` with the areas' `commerce2-partner.css`, plus `approvals.css` and `quotepricing.css`), light and dark. The dealer locator: its own `partner-locator.css` on the storefront tokens, so it follows the store's colour scheme like the other pages (`--cb-locator-*` on `.cb-locator-view` are read from `--cb-primary`, `--cb-text`, `--cb-surface`, `--cb-ground`, `--cb-border`; only the map's land, water and borders keep `light-dark()` pairs of their own; the store's colour is `--cb-locator-accent`, what is drawn with it `--cb-locator-tint`, a logo's ground `--cb-locator-logo-ground`), sizes in px or `--cbx-rem`. The chosen dealer's name stays on the map: right of the pin, else left of it, else above it. |
| **Templates** | `views/quotepricing/tmpl/default.php` (the list), `quote.php` (one quote, `layout=quote`); `views/approvals/tmpl/default.php` (+ the parts `row.php`, `account.php`, `quote.php`, `request.php`, `facts.php`, `decision.php`, `decided.php`, each overridden alone; the new company's form is `views/companyrequestform/tmpl/`); `views/partnerlocator/tmpl/default.php`; `views/commerce2unavailable/tmpl/default.php` |
| **Root element** | `div.cb-content.kenedo-view` plus: `.view-quotepricing.commerce2-partner-view.cb-quote-pricing-view`; `.view-approvals.commerce2-partner-view.cb-approvals-view`; `.view-partnerlocator.cb-locator-view.cb-locator-map-<own, google>`; `.view-commerce2unavailable.commerce2-partner-view.commerce2-unavailable-view.commerce2-unavailable-<area>.commerce2-unavailable-reason-<reason>` |
| **Styles** | Pricing: `storefront.css`, `commerce2-partner.css`, `approvals.css`, `quotepricing.css`; Approvals: `storefront.css`, `commerce2-partner.css`, `approvals.css`; Unavailable: `storefront.css`, `commerce2-partner.css`; Locator: `partner-locator.css` only; all in `assets/css/`, plus `tom-select.bootstrap5.css` (not on the unavailable page) |
| **Scripts** | Pricing: once `configbox/xhrforms::initXhrForms`, `configbox/quotelineprices::init`; each `configbox/formissues::initEach`, `configbox/approvals::initSelectsEach`. Approvals: the same plus once `configbox/approvals::initApprovals`. Locator: each `configbox/partnerLocator::initEach` (config in `script.cb-locator-config`). Unavailable: none |
| **Requests** | Pages `option=com_configbox&view=quotepricing` (filters `f[...]`, `page`), `view=quotepricing&layout=quote&id=<quote>` (forms post back with `act=...`, PDF `act=pdf`), `view=approvals` (decisions post `act=decide`; `kind`, `open`), `view=partnerlocator`; locator XHR `controller=partnerlocator&task=locate`, `reverse`, `sendMessage`, map outlines from `assets/geo/` |
| **Data** | Pricing: the list's rows and one quote's `$this->detail` from `ConfigboxQuotePricing`, built on the `#__cbx_quote` row. Approvals: `$this->groups` and `$this->history` from `ConfigboxApprovals`. Locator: `$this->partners`, plain arrays from `ConfigboxPartnerLocator::getPublicPartners()`. Not available: a few strings. See [Data](#data) |
| **Texts** | `QUOTE_PRICING_*`, `APPROVALS_*`, `LOCATOR_*`, `LINE_*`, shared `COMMERCE2_*`, most with an English default; override in `language_overrides/<tag>/overrides.ini` |

## Questions for this screen

Ask these after the [nine questions](../com_configbox_storefront_design.md#1-questions-to-ask-before-designing-a-screen)
about the store. If nobody answers, use the defaults in brackets.

1. Which page: pricing quotes, approvals, the dealer locator or "Not available"? They have different
   readers. *(design the one asked for)*
2. **Pricing quotes:** the list or one quote, and how many wait? *(one quote)*
3. **Approvals:** is there something to decide, and may this person decide it? *(yes to both)*
4. **Dealer locator:** how many dealers are found, and is the map shown? *(several, with the map)*
5. **Not available:** why does the visitor land there? The text says it. *(Commerce is off)*

The wording of this screen, text by text: [Default texts](texts/more-commerce-pages.md).

## Pricing quotes

**The list**: "Quotes" with a badge "%s waiting for prices"; a filter card of up to twelve fields
(quote number, pricing, from, status, customer; sales partner, regional sales manager, released by,
partner country; requested between, released between, net amount; "Price requested only", "Past
their validity only"; **Show**, "Reset %s filters"); the table (quote with revision, status,
pricing, customer, sales partner or "Direct customer", regional sales manager, requested, released,
net); 25 per page.

The page is a menu item of the type **Quotes (pricing)**, shown to the **Website group for quote
pricing**.

**One quote**: "Quote %s" with badges (status or Expired, sales partner or direct customer, manual or
automatic pricing, revision); PDF buttons ("PDF for the end customer" and "PDF for the sales partner"
on a partner's quote, "Open PDF" on a direct customer's) and, for staff with a back-office login,
"In the back office"; customer, sales partner and dates; "Note from the buyer"; "Your message to the customer"; **What is
quoted**: list price, unit price as a field ("Back to the list price"; only with **Approvers and staff may set
their own line prices**, else the calculated prices stay), line total, tax, a warning
"Below the list price"; "Discount on the quote (%)", **Save prices**, valid until, **Release prices
to the customer**; "Cannot price it as it is?" with **Return for changes** and **Decline** (a message
is required); an internal note; earlier revisions.

Messages: "This page is for the people who price quotes. Your account may not price quotes.", "This
quote is not there, or not yours to price.", "No quote matches.", "As calculated - the customer sees
no prices until you release them."

### Interactions

The list filters with a plain page load; the forms of one quote are sent without one
(`configbox/xhrforms`): the page is fetched again and put in place, and a notice at the foot of the
window says what happened for 5 seconds.

**The list**

| Control | What happens | Feedback | Afterwards | Phone |
|---|---|---|---|---|
| **%s waiting for prices** (the badge) | Loads the list narrowed to "Price requested only" | Normal link | The list, filtered | Same |
| The filter fields, **Price requested only**, **Past their validity only** | Nothing until **Show** | The pickers are Tom Selects; sales partner, regional sales manager, released by and partner country can be searched | – | The date and amount ranges take one column instead of two below 576px |
| **Show** | Loads the page with the filters in its address | Normal page load | The list, filtered; the count reads "%s quotes" | Same |
| **Reset %s filters** | Loads the page without filters | Normal link | The whole list | Same |
| A quote number | Loads that quote | Normal link | [One quote](#pricing-quotes), below | Same |
| **Newer**, **Older** | Pages of 25, with "%1$s to %2$s of %3$s" | Normal link | The next or earlier page | Same |
| **Back to approvals** | Shown when the list was opened from the approvals page | Normal link | The [approvals page](#approvals) | Same |

**One quote**

| Control | What happens | Feedback | Afterwards | Phone |
|---|---|---|---|---|
| **All quotes**, **Back to approvals** | Load the list, or the approvals page when the quote was opened from there | Normal link | [The list](#pricing-quotes) or the [approvals page](#approvals) | Same |
| **PDF for the end customer**, **PDF for the sales partner**, **Open PDF** | Open the PDF in a new tab | Normal link | The quote stays open | Same |
| **In the back office** | Opens the quote in the back office, in a new tab | Normal link | The back office | Same |
| **Unit price, net** (a field per line) | Typing a price other than the list price shows **Back to the list price** beside it | A wrong price is marked when the field is left: "%s is not a price.", "A price cannot be below zero." | Focus stays | The lines become one card per line below 576px |
| **Back to the list price** | Puts the list price back into the field | The button hides again | The focus goes to the field | Same |
| **Save prices** | Saves the unit prices and "Discount on the quote (%)" without releasing them | The button is busy and "Saving..." shows beside the buttons; a refusal is marked under its field, else in the summary above the form, and the first marked field takes the focus | The page in place, with "The prices are saved." (or a warning about prices below the list price) | Same |
| **Valid until**, **Release prices to the customer** | Saves any changed prices and the discount, then releases the quote | As Save prices | The page in place, with "The prices are released. The customer can see them now and accept the quote."; the customer is told by e-mail | Same |
| **Message to the customer**, **Return for changes** / **Decline** | Answers the request without prices; the message is required | An empty message is marked "Please fill in this field." before anything is sent; then as Save prices | "Returned for changes. The customer got your message by e-mail and can amend the quote." or "Declined. The customer got your message by e-mail." | Same |
| **Internal note**, **Save note** | Saves the note only the store's people see | As Save prices | "The internal note is saved."; "Last changed %s by %s" under it | Same |
| **Earlier revisions (%s)** | A disclosure opens each earlier revision | – | Stays open until closed | Same |

When somebody else answered the request first, any answer is refused with "Somebody else answered this
quote request first. The page shows what was decided."; anything else that fails says "That did not
work. Please try again, or do it in the back office." A visitor who is not signed in goes to the
sign-in with "Please sign in to see the quotes." and comes back to the page afterwards. A form cannot
be sent twice while it is on its way.

## Approvals

"Approvals"; "What waits for your decision. The person who asked is told by e-mail." Tabs with their counts: "All",
"Accounts", "Quotes", "Orders", "Changed details", "AI agent use", "System accesses" - only those with something
waiting - and "Decided". Under a tab, one row per request: who or what, the amount where there is one, how long ago.
The oldest comes first. A row opens to the details and the decision; one is open at a time.

- **An account request:** their own words and the facts, then "Which sales partner is it for?" (or "Which company is
  it for?"): the store's company that sounds like theirs, "A new company", or another one from a searchable list.
- **A quote waiting for prices:** its lines with an editable unit price, "Discount on the quote (%)", "Valid until",
  and "Internal note". Without leave to set prices, the prices are plain text.
- **Everything else:** the facts, with "Look at it in full" where there is a page for it.

"Decided" lists the last 20 decisions. Empty: "Nothing waits for your decision". Below 576px facts and fields go to
one column.

### Interactions

Decisions are sent without a page load (`configbox/requestRows`). The row becomes one line that says what happened,
and the counts go down. Without the script every row is open and its form posts as usual.

| Control | What happens | Feedback | Afterwards | Phone |
|---|---|---|---|---|
| A tab | Loads the page narrowed to it (`kind=`, a tab's key or a kind of request) | Normal link; the current tab has `aria-current` | The same page, narrowed | The tabs scroll sideways |
| A row | Opens or closes it | The arrow turns; `aria-expanded` | The row that was open closes | The amount goes below the name |
| **All quotes waiting for prices** (quotes) | Loads the pricing list narrowed to "Price requested only" | Normal link | [Pricing quotes](#pricing-quotes), with **Back to approvals** | Same |
| **Look at it in full** | Loads the quote: the pricing page for quote requests and AI agents' orders, the buyer's quote page for orders above a limit | Normal link | [One quote to price](#pricing-quotes) or [the quote page](quote-and-order.md#the-quote), both with **Back to approvals** | Same |
| **A new company** | The button reads "Create the company and approve" and opens the whole company form in a dialog, filled in from the request | A busy button while the form loads | The company is stored and the request approved together; a refusal is marked in the dialog | The dialog fills the screen |
| **Add a message** | Shows the message field | – | Goes along with the approval | Same |
| **Save for later** (quotes) | Saves the prices, discount and note without deciding | The button is busy; "Saved" shows under the buttons; a refusal is marked at its field | The row stays open, its amount follows | Same |
| **Approve** / **Release prices to the customer** | Decides; a quote is released with the prices, discount and validity in the fields | The button is busy; a refusal is marked at its field | The row's line says what happened | Same |
| **Return for changes** (quotes), then **Return the quote** | Asks "What should they change?" (needed) and sends the quote back | As Approve | As Approve | Same |
| **Decline**, then **Decline the request** / **Decline the quote** | Asks for the reason: needed for a quote, else optional. **Back** leaves the step | As Approve | As Approve | Same |
| An entry under **Decided** | Loads the page of what was decided; an entry that only the back office shows opens there, in a new tab ("Opens in the back office, in a new tab") | Normal link | The quote, or the back office | The table scrolls sideways if needed |
| **To your customer area** | Loads the customer area | Normal link | [Customer area](customer-area.md#overview) | Same |

A company approver approving an order that an AI agent placed gets "Approved. An AI agent placed this
order, so it now waits for the store's approval."; a decision that fails says "That did not work.
Please try again, or decide it in the back office." A visitor who is not signed in goes to the sign-in
with "Please sign in to see the approvals that wait for you." Whoever decides first decides.

## Dealer locator

![The dealer locator: the title and introduction, the search (country, postal code, Search, Use my location), the list "All sales partners" with pins, names and places, and the built-in map with pins and zoom buttons. The map stays light in the dark scheme.](img/dealer-locator-1440.webp)

*The dealer locator · wide screen, 1440 px*

![The dealer locator on a phone: the search, then the map above the list.](img/dealer-locator-390.webp)

*The dealer locator · phone, 390 px wide*

1. An introduction.
2. **Search**: country (grouped "Countries with sales partners" and "All countries", preset from the
   visitor's location), postal code ("e.g. 4020"), **Search**, **Use my location**, a live status
   line.
3. **The list and the map** side by side (list 300 to 400px): "All sales partners", "%s sales
   partners", rows with a pin, name, place and tags (distance, "Sells in %s", "Not on the map yet");
   a partner's detail (back to the list, logo, address, directions, phone, website, **Send a
   message**); the map, built in (zoom, "Show all sales partners", tooltips) or Google Maps.
4. **Contact dialog**: name, e-mail, phone, postal code, message, a privacy line, **Cancel**, **Send
   message**, then a thank-you.

Messages: "There are no sales partners to show yet. Please contact us directly.", "We could not find
that postal code, so the partners are sorted by how closely their postal codes match.", "No sales
partner is based in %s - these are the nearest.", "Please choose a country, or enter a postal code.",
"Finding your location…", location denied ("…You can search by country and postal code instead."),
"The map could not be loaded. The list below has every sales partner.", "%s sales partners here -
zoom in to tell them apart", "Sending…", and the contact form's field errors.

**Below 860px** the map moves above the list (280 to 440px high) and zoom moves top right. **Below
576px** the dialog goes full screen; **below 480px** the contact fields go to one column.

Settings (Settings › Dealer locator): **Turn on the dealer locator** (off: the page does not exist),
**Map** (built-in or Google Maps with **Google Maps API key**), **Find places with**, **Visitors can
send a sales partner a message**; per partner **Show on the dealer locator**. Paused partners are
never shown; "Send a message" only for partners with a recipient.

### Interactions

The page arrives complete, with every partner and its details; `configbox/partnerLocator` adds the
map, the search and the contact dialog. Nothing on it reloads the page.

| Control | What happens | Feedback | Afterwards | Phone |
|---|---|---|---|---|
| **Country** | Chooses the country to search in; preset from the visitor's location where the store looks it up | Searchable (Tom Select) | Focus stays | Same |
| **Postal code** | Enter searches | – | As Search | Same |
| **Search** | Asks the server where the postal code is, then sorts the list by distance; a country alone puts its partners first | The button is busy (spinner, disabled). In the status line: "Please choose a country, or enter a postal code." when both are empty; "We could not find that postal code, so the partners are sorted by how closely their postal codes match."; "No sales partner is based in %s - these are the nearest."; "The search did not work. Please try again."; too many searches: "That was a lot at once. Please wait a minute and try again." | The list's title becomes "Sales partners nearest to %s" or "Sales partners for %s", distances and "Sells in %s" appear on the rows, the list scrolls to its top, an open partner closes, and the map zooms to the nearest three (to the country's partners for a country alone) | Same |
| **Use my location** (not shown in a browser without location) | The browser asks to share the location; the list is sorted by distance from it | Busy; "Finding your location…"; refused: "Your browser did not share your location. You can search by country and postal code instead."; not found: "Your location could not be found. You can search by country and postal code instead." | "Sales partners nearest to you"; the country and postal code are filled in once the server has named them | Same |
| A partner in the list | Shows the partner's details in place of the list | The pin on the map is highlighted with the partner's name beside it | The details take the focus; the address ends in `#dealer-<id>` (no new history entry); the map zooms to the partner, and to the searched place with it | Below 860px the details scroll into view |
| Pointing at a partner in the list | Highlights its pin | – | – | Needs a mouse |
| A pin on the map | As choosing the partner in the list; Enter and Space work on a focused pin | Its name as a tooltip | As above | Same |
| A numbered circle on the map | Zooms in to the partners it stands for | Tooltip "%s sales partners here - zoom in to tell them apart" | – | Same |
| **+**, **−** (built-in map) | Zoom the map in or out | – | – | Below 860px the buttons sit top right |
| **Show all sales partners** (the frame button, built-in map) | Shows every partner: the list by name, its title "All sales partners", the map fitted to all | – | An open partner closes | As + and − |
| Ctrl or ⌘ with the wheel, a touchpad pinch, double-click, dragging | Zoom and move the built-in map; the plain wheel scrolls the page | – | – | One finger scrolls the page, two fingers move and zoom the map |
| **Back to the list**, or Esc while a partner is open | Shows the list again | – | The focus returns to that partner's row; `#dealer-<id>` leaves the address | Same |
| **Directions**, the phone number, the website | Leave the shop: Google Maps directions and the website in a new tab, the number as a `tel:` link | Normal links | Outside the shop | The number dials on a phone |
| **Send a message** | Opens the dialog "Send a message" with the partner's name and town; the message is emptied for another partner, the postal code is taken from the search | – | The focus goes to Name, or to Message when the name is filled in | The dialog fills the screen below 576px; the fields are one column below 480px |
| **Send message** | Checks the fields, then sends the message | "Please enter your name.", "Please enter a valid e-mail address, so the sales partner can answer you.", "Please write a few words about what you are looking for." under the fields, the first one focused; while sending the button is busy and reads "Sending…"; failure: "Your message could not be sent. Please try again later, or call the sales partner." or the server's reason above the buttons | The form gives way to "Thank you - your message is on its way. The sales partner will get back to you by e-mail." with **Close**, which takes the focus | Same |
| **Cancel**, **Close**, the close button | Close the dialog | – | The partner's details | Same |

Opening the page with `#dealer-<id>` opens that partner at once, and changing the address's hash
opens or closes one. When the map cannot be loaded, the list stays complete and the map's place says
"The map could not be loaded. The list below has every sales partner."; when Google refuses the key,
the built-in map takes over. Each step (search, use of the location, a partner opened, the dialog
opened, a message sent or failed) is also a DOM event `cbx:dealer-locator:<step>` for tracking.

## Not available

`commerce2unavailable` answers wherever a Commerce page is reached while its feature is off: "This
area is not available in this store", "This store does not work with sales partners", "This store
does not set up company accounts", or "The partner area is not available right now…", under the
area's header, with **See our products** or **Go to the home page**.

### Interactions

The page has one control.

| Control | What happens | Feedback | Afterwards | Phone |
|---|---|---|---|---|
| **See our products** | Loads the product list set for continuing to shop (on Magento, the shop's start page) | Normal link | [Product list](product-list.md) | Same |
| **Go to the home page** (when no product list is set) | Loads the site's home page | Normal link | The host site's home page | Same |

## How it connects

| Direction | Screen | When |
|---|---|---|
| From | The menu item **Quotes (pricing)**, the request e-mail's button | Pricing: a person who prices quotes; signed out, the sign-in comes first |
| From | [Approvals page](#approvals), **All quotes waiting for prices** and **Look at it in full** | Pricing, one quote: a quote request or an AI agent's order |
| From | [Customer area](customer-area.md#approvals), "All approvals that wait for you, on one page" on the Approvals tab | Approvals: a company approver, or a store approver |
| From | The menu item **Approvals**, the e-mails to the people who decide | Approvals |
| From | The host's menu item or link to the dealer locator | Dealer locator: **Turn on sales partners** and **Turn on the dealer locator** |
| From | The [customer area](customer-area.md#overview), the [partner area](partner-area.md#states-before-the-area), pricing, approvals, the company account and the request pages | Not available: the page's feature is off |
| To | [One quote to price](#pricing-quotes) | A quote number in the pricing list; **Look at it in full** on a quote request or an AI agent's order; an entry under **Decided** |
| To | [The quote page](quote-and-order.md#the-quote) | **Look at it in full** on an order above a company limit; an entry under **Decided** |
| To | [Approvals page](#approvals) | **Back to approvals**, when pricing was opened from there |
| To | [Customer area](customer-area.md#overview) | **To your customer area** on the approvals page |
| To | The back office, in a new tab | **In the back office** on one quote; back-office entries under **Decided** |
| To | Outside the shop | The locator's **Directions**, phone number and website |
| To | [Product list](product-list.md) or the home page | **See our products**, **Go to the home page** on the not-available page |

<!-- FLOWS: generated by docs/internal/tools/storefront_flows.py -->
**In these flows:** [Requesting a quote and turning it into an order](flows.md#requesting-a-quote-and-turning-it-into-an-order) · [Quoting and ordering for a partner's customer](flows.md#quoting-and-ordering-for-a-partners-customer) · [Purchasing systems and AI assistants](flows.md#purchasing-systems-and-ai-assistants)
<!-- /FLOWS -->

## Data

What the templates have to show, where it comes from, and its shape. Each page's templates read from
`$this`, the view object, and each view class declares its properties with a doc comment, so these
files are the list of what a template can use: `src/Sales/Views/QuotePricingView.php`
(`ConfigboxViewQuotepricing`), `src/Sales/Views/ApprovalsView.php` (`ConfigboxViewApprovals`),
`src/Customer/Views/PartnerLocatorView.php` (`ConfigboxViewPartnerlocator`) and
`src/Sales/Views/Commerce2UnavailableView.php` (`ConfigboxViewCommerce2Unavailable`).

### Data: pricing quotes

| On `$this` | What it holds | Comes from | Shape |
|---|---|---|---|
| `rows`, `total`, `page`, `waiting` | The list: the quotes of this page (25), how many match, the page, how many wait for prices | `ConfigboxQuotePricing::find()` | `rows`: objects with `id`, `quote_number`, `status`, `pricing_mode`, `requested_at`, `released_at`, `released_by`, `valid_until`, `total_net`, `currency`, `customer_name`, `partner_name`, `partner_code`, `manager_name`, `country_code`, …; the rest integers |
| `filters`, `activeFilters`, `choices` | What the list is narrowed to, how many filters are set, the dropdowns' choices | `ConfigboxQuotePricing::cleanFilters()`, `getFilterChoices()` | `filters`: name => value; `choices`: `managers`, `partners`, `releasedBy`, `countries`, each id => name |
| `addedFilters` | The filters a store added to the quote lists (classes in `src/Sales/Quotes/Filters/` of the customization folder, see [a filter of your own](../com_configbox_back_office_documents.md#5-a-filter-of-your-own-in-the-quote-lists)). `default.php` writes their inputs after its own, the checkboxes with its checkboxes | `QuoteListFilters::getAddedFilters()` | key => `QuoteListFilter` object, in the order of their positions: `getLabel()`, `getInput()`, `getChoices()`, `getDefault()`; the value is `filters[key]` |
| `detail` | One quote (`layout=quote`): everything the pricing page shows, the internal note included | `ConfigboxQuotePricing::getDetail()` | Array: `quote` (the `#__cbx_quote` row, the `quote` record's fields), `projection` (the quote as `Commerce2QuoteService::projectQuote()` gives it, prices always in), `customer` (the `#__cbx_party` row), `partner` (the `#__cbx_company` row with `manager_*`), `lines` (arrays: `title`, `code`, `quantity`, `unitNet`, `calculatedUnitNet`, `totalNet`, `taxRate`, `selections`, …), `revisions`, `releasedBy`, `internalNote`, … |
| `earnings` | What a sales partner earns on it | `Commerce2CommissionService::getEarnings()` | Array of decimal strings, or `null` |
| `allowed`, `mayPrice`, `priceBlocker`, `maySetPrices`, `setPricesBlocker` | Whether the person may use the page, release prices and set the store's own prices | `ConfigboxQuotePricing::mayPrice()`, `ConfigboxApprovals::getBlocker()`, `ConfigboxLinePrices::getStaffBlocker()` | Booleans; the blockers are sentences, `''` when nothing blocks |
| `partnerGroup`, `suggestedValidUntil` | The partner's customer group; the "Valid until" the form suggests | the view class | Strings (`Y-m-d` for the date) |
| `urlList`, `urlQuote`, `urlBackOffice`, `urlBackToApprovals` | The page's addresses; `''` where a link is not offered. The PDF links are built in `quote.php` from `getPageLink()` with `act=pdf` (`urlPdf` is declared but not set) | `ConfigboxQuotePricing::getPageLink()`, `ConfigboxApprovals` | Strings; `getListUrl()` builds a list address with changed filters |

### Data: approvals

| On `$this` | What it holds | Comes from | Shape |
|---|---|---|---|
| `groups`, `total` | What the open tab shows; how many wait in all | `ConfigboxApprovals::getPending()` | tab key => `{label, items, link, linkLabel}`; each item an object with `type`, `typeLabel`, `id`, `key`, `title`, `subtitle`, `requestedAt`, `requestedBy`, `facts`, `said`, `amount`, `mayDecide`, `blocker`, `decisions`, `link`, `backOfficeLink`, `row`, and what `describeItem()` adds: `tab`, `template`, `sub`, `ago`, `person`, `companyFormUrl`, `question`, `choices`, `choice`, `matchId`, `companies` |
| `tabs`, `kind`, `item` | The tabs; the one that is open (`''` = All, `decided`); the request a part is rendering | the view class, `getTabDefinitions()` | tab key => `{label, count, url, active}`; string; object |
| `history` | The tab Decided (the last 20) | `ConfigboxApprovals::getHistory()` | Objects with `type`, `typeLabel`, `title`, `subtitle`, `outcome`, `decidedAt`, `decidedBy` |
| `adjust`, `open` | Per quote waiting for prices, what its price fields need; the request that starts open | `ConfigboxQuotePricing::getDetail()`, `ConfigboxLinePrices::getStaffBlocker()` | approval key => `{detail, maySetPrices, pricesBlocker, suggestedValidUntil}`, `detail` as on the pricing page; an approval key |
| `partners`, `customerCompanies` | The companies an account request may be approved for | `#__cbx_company`, read by the view class | id => company name |
| `urlPage`, `urlCustomerArea`, `urlPricingList` | The page's own address and its links | `ConfigboxApprovals`, `ConfigboxCommerce2CustomerArea` | Strings; `linkTo()` adds the way back to a link |

### Data: dealer locator

| On `$this` | What it holds | Comes from | Shape |
|---|---|---|---|
| `partners` | Every listed sales partner, with nothing that is not on a business card | `ConfigboxPartnerLocator::getPublicPartners()` | Arrays: `id`, `name`, `street`, `postal`, `city`, `region`, `country`, `countryName`, `phone`, `phoneHref`, `website`, `websiteLabel`, `logo`, `lat`, `lng`, `serves`, `canContact` |
| `countries`, `partnerCountries`, `presetCountry` | The search's countries, those with partners, the country the search starts with | `ConfigboxCommerce2Territory::getCountries()`, `ConfigboxLocationHelper::getCountryCodeByIp()` | code => name; string |
| `presetPostal`, `searchAtOnce` | What somebody entered who pressed Search before the page's script was ready; the form prints it back and the script searches at once (`data-search-at-once`) | the posted search | string; bool |
| `contactEnabled`, `mapProvider` | Whether visitors may write to a partner; `own` or `google` | `ConfigboxPartnerLocator` | Boolean; string |
| `config` | What the script reads from `script.cb-locator-config`: the partners again, the map, the endpoints, the texts | the view class | Array, printed as JSON |

### Data: not available

`area` (`customer` or `partner`), `reason` (`commerce_off`, `partners_off`, `partners_unavailable`,
`customers_off`), `message`, `urlContinue` and `labelContinue`, all strings set by
`ConfigboxViewCommerce2Unavailable::prepareTemplateVars()` from the store's settings.

The pricing and approvals pages read the quote and company rows straight from their tables, not through
`getRecord()`, so they are plain objects with the fields of the `quote`, `party` and `company` records
(`generated/records/read/quote.php`, `party.php`, `company.php`; see
[Type generation](../../technical/com_configbox_type_generation.md) and
[the KenedoModel](../../technical/com_configbox_kenedo_model.md)). A store's own fields added through
`model_property_customization/` are on these rows when their column is in the same table. Everything
else on these pages is plain arrays and objects that the helper methods named above build and describe
in their doc comments. The same partners as a customer's AI agent finds them:
[`cbx_shop_find_dealers`](../../technical/reference/storefront-mcp/cbx_shop_find_dealers.md).

To give a template more to show, override the view class or the model as
[Controllers & models](../com_configbox_overriding_controllers_and_models.md) describes, and read the
added value from `$this` in your template override.

## Technical details

Where a coding agent looks:

- Change the markup: [Overriding views and templates](../com_configbox_overriding_views_and_templates.md), with the templates in the table above.
- Restyle: [the design guide](../com_configbox_storefront_design.md) for tokens and component classes, [Assets and AMD](../com_configbox_assets_and_amd.md) for `custom.css`.
- Add behaviour: [Assets and AMD](../com_configbox_assets_and_amd.md) for your own modules and `cbViewInjected` (sent after `configbox/xhrforms` puts a fresh view of pricing or approvals in place); the locator's steps as `cbx:dealer-locator:<step>` events. Server-side reactions in [Events and observers](../com_configbox_events_and_observers.md); prices released, returned or declined and approvals decided are also sent as [webhooks](../../technical/com_configbox_webhooks.md#events).
- Change a text: [Language overrides](../com_configbox_language_overrides.md), with the keys above.
- Change what a request does: [Overriding controllers and models](../com_configbox_overriding_controllers_and_models.md) (controllers `quotepricing`, `approvals` and `partnerlocator`; the not-available page is shown by the controllers of the pages it stands in for).
- How the parts behave underneath: [the pricing pages](../../technical/com_configbox_quote_pricing.md#the-storefront-pages---viewquotepricing) and [deciding a quote request](../../technical/com_configbox_quote_pricing.md#deciding---release-return-decline), [line prices and the quote discount](../../technical/com_configbox_quote_line_prices.md), [the approvals page](../../technical/com_configbox_approvals.md#the-storefront-page) and [the kinds of approval](../../technical/com_configbox_approvals.md#the-kinds), [AI agents' orders and the store's approval](../../technical/com_configbox_agent_access_and_order_approval.md); the locator's settings and its tracking events in [Set up the dealer locator](../../admin-guide/commerce/set-up-the-dealer-locator.md#for-your-web-agency-conversion-tracking).
- What the screens are for: [US-6a.5 and US-6a.8](../../functional/com_configbox_user_stories.md#epic-6a--sales-partners-and-company-accounts-commerce); who sees them: [who the visitor is](../../functional/com_configbox_storefront_screens.md#13-who-the-visitor-is) and [Commerce off, evaluation or live](../../functional/com_configbox_storefront_screens.md#11-commerce-off-evaluation-or-live).

- Pricing sends its forms through `configbox/xhrforms` (`data-xhr-form`), which fetches the page again and replaces the view; approvals send theirs through `configbox/requestRows` (`data-request-form`); `configbox/quotelineprices` handles the unit price fields (`data-list-price`, the "Back to the list price" control `.cb-quote-pricing-reset`). Phone lists use `.cb-line-cards`.
- Parts: pricing `.cb-quote-pricing-table`, `.cb-quote-pricing-row`; approvals `.cb-approvals-tab[data-kind]`, `.cb-approval-item[data-kind][data-approval-id]`, `.cb-approvals-history`; locator `#cb-dealer-locator.cb-locator`, `.cb-locator-item[data-partner-id]`, `.cb-locator-detail`.
- A request on the approvals page is made of parts: `row.php` (the row), then the part in `$this->item->template` (`account.php`, `quote.php` or `request.php`, with `facts.php`), then `decision.php`. Each reads `$this->item`; copy only the one you change to `data/customization/templates/approvals/`. The events `onConfigBoxApprovalTabs` and `onConfigBoxApprovalItem` change tabs, facts and the part without a template. What a copied part keeps: [the hooks of the rows](../com_configbox_back_office_screens.md#3-account-requests).
- The form of a new company is the same as in the back office, with a store's own company fields in it: [the form of a new company](../com_configbox_back_office_screens.md#the-form-of-a-new-company).
- What the templates read: `quotepricing/default.php` `rows`, `total`, `page`, `filters`, `activeFilters`, `choices`, `waiting`, `allowed`, `urlList`, `urlBackToApprovals` and the methods `getListUrl()`, `when()`; `quotepricing/quote.php` `detail`, `earnings`, `allowed`, `mayPrice`, `maySetPrices`, `priceBlocker`, `setPricesBlocker`, `partnerGroup`, `suggestedValidUntil`, `urlList`, `urlQuote`, `urlBackOffice`, `urlBackToApprovals`, `when()`; `approvals/default.php` and its parts `groups`, `tabs`, `kind`, `item`, `total`, `history`, `adjust`, `open`, `partners`, `customerCompanies`, `urlPage`, `urlCustomerArea`, `linkTo()`. Each is declared in its view class. The approvals script (`assets/javascript/approvals.js`) reads `.cb-approvals-view` and `.cb-approval-company-select`: an override keeps them.
- The kinds of approval and the filters of the pricing list are fixed in code (`ConfigboxApprovals`, `ConfigboxQuotePricing`); a store cannot add a kind.
- The locator reads everything (partners, map provider, endpoints, texts) from the JSON in `script.cb-locator-config`; a custom template keeps that element, `#cb-dealer-locator`, and the `data-partner-id` on list items and detail panels. Map: `cb-locator-map-own` (built-in, `assets/geo/world.json`) or `cb-locator-map-google` (only with a Google key; without one the built-in map shows).
- `commerce2unavailable` is never addressed directly: controllers call `ConfigboxViewCommerce2Unavailable::show($area, $reason)` when a page's feature is off.

The override paths per platform are in [Overriding views and templates](../com_configbox_overriding_views_and_templates.md); scripts in [Assets and AMD](../com_configbox_assets_and_amd.md).

