# Manual pricing - who prices quotes, the pricing pages, decline, return and amend

> **Audience:** developers · **Since:** 3.8.190 · **Last reviewed:** 2026-12-24

A quote gets its prices one of two ways, set per store and per sales partner (`pricing_mode`):

- **Automatic pricing** (`auto`) - the quote shows the calculated prices at once.
- **Manual pricing** (`on_request`) - the quote arrives without prices for the buyer, and somebody
  of the store releases them.

3.8.190 gives manual pricing its own people, pages and answers: a permission and website group for
the people who price, a setting for who is told, an e-mail with a button to a pricing page on the
website, a store-wide quote list with filters (storefront and back office), and two answers besides
releasing - **decline** (final) and **return for changes** (the buyer amends the same quote and asks
again). The store can keep an **internal note** on every quote.

Code: the services in `src/Pricing/QuotePricing/` and `src/Sales/Quotes/` (below; `ConfigboxQuotePricing`
in `helpers/quotepricing.php` forwards to them) - who may price, who is told, the mails, the pricing pages'
data, the list query. `Commerce2QuoteService` (`helpers/commerce2quote.php`) -
`decline()`, `copyToCart()`, `amendFromCart()`, `getRevisions()`. Deciding goes through the approvals
model, kind `price_release` (see [Approvals](com_configbox_approvals.md)).

## The classes

Since CBX 4.2 the code is eleven services in `src/Pricing/QuotePricing/` (namespace
`Rovexo\CbxCore\Pricing\QuotePricing`) and two in `src/Sales/Quotes/` (the quote lists).
`ConfigboxQuotePricing` keeps every public method and constant it had and forwards to them, so the old
names in this guide and in a store's own code keep working
(`docs/internal/modernization/old-and-new-names.md` has each one). New code asks for the service:
`Cbx::get(QuotePricingPermissions::class)->mayPriceQuote($quote)`.

| Service | What it does | `ConfigboxQuotePricing` methods it answers |
|---|---|---|
| `QuotePricerSettings` | Who is told about a quote that waits for prices: the setting and the accounts the store named | `getMode()`, `getModeChoices()`, `getAccountIds()` |
| `QuotePricerAccounts` | Names those accounts; the website group for quote pricing follows | `setAccountIds()` (`set()`) |
| `QuotePricingPermissions` | Who may price: the permission "Price quotes", an account the store named, a regional sales manager's own partners | `mayPrice()`, `backOfficeUserMayPrice()`, `mayPriceQuote()`, `mayViewQuote()`, `getPricerAccounts()` (`getPermittedAccounts()`), `flushCache()` (`forget()`) |
| `QuoteFieldRules` | Which fields of a stored quote only somebody who may price it can change: the amounts, how it gets its prices, the release, and that it waits for prices no longer. Saving the quote's form asks it | `getRefusedField()` |
| `QuotePricingRecipients` | The people told about a quote: who prices it, who asked for it | `getRecipients()` (`getPricers()`), `getManagerUserIdOfQuote()` (`getManagerUserId()`); new: `getBuyer()` |
| `QuotePricingMails` | Writes the mails about a quote | `composeRequestMail()` (`composeRequest()`), `composeReleaseMail()` (`composeRelease()`), `composeDeclineMail()` (`composeDecline()`) |
| `QuotePricingNotifications` | Sends them, each in the person's language; keeps what went out in the request | `notifyRequested()`, `notifyBuyerOfRelease()`, `notifyBuyerOfDecline()`; new: `getDispatched()`, `forget()` |
| `QuotePricingLinks` | The addresses of the storefront's pricing pages | `getPageLink()`, `getStorefrontUrl()` |
| `QuotePricingDetails` | A quote as the people who price it see it | `getQuoteRow()`, `getDetail()` |
| `QuoteInternalNotes` | The internal note of a quote | `setInternalNote()` (`set()`) |
| `QuotePriceChanges` | Saving and releasing a quote's prices, the one way every page does it | `postedUnitPrices()` (`readPostedUnitPrices()`), `savePrices()` (`save()`), `releasePrices()` (`release()`) |
| `PricerNames` | What the people who worked on a quote's prices are called | `getUserName()` (`getAccountName()`), `getReleaserName()` |
| `Sales\Quotes\QuoteListFilters` | The filters of both quote lists: which there are (the lists' own and a store's), cleaning a request's values, the dropdowns, the back office's list narrowed to some | `getFilterDefaults()` (`getDefaults()`), `cleanFilters()` (`clean()`), `getFilterChoices()` (`getChoices()`), `getListLink()`; new: `getAll()`, `getByPosition()`, `getPanelFilters()`, `getAddedFilters()`, `getRememberedChoices()`, `forget()` |
| `Sales\Quotes\QuoteListFilter` | One filter: key, label, input, choices, cleaning its value, its condition. The lists' own are the 19 classes of `Sales\Quotes\Filters\` | new |
| `Sales\Quotes\QuoteListCondition` | What a filter adds to the query: SQL with named placeholders, and their values | new |
| `Sales\Quotes\QuoteList` | The quotes that match the filters, for the storefront page and as a condition for the back office's list | `find()`, `getListCondition()` |

A store changes one of them with a class of its own that extends it
([Service classes](../customization/com_configbox_service_classes.md)); the old names then use the store's
class as well, and so do the services that are handed it (a store's `QuotePricingRecipients` decides who
gets the mails `QuotePricingNotifications` sends). The helper methods the old class kept to itself
(`composeMail()`, `send()`, `backOfficeRecipient()`, `getBuyerRecipient()`, `getConditions()`) are methods of the
services now.

Three things read differently than before 4.2, each only for input no page sends: the request mail of a
quote that is not there is a `KenedoNotFoundException` (it was a mail without a quote); `getPageLink()` with
text that is no number is the list (it was the page of quote 0); a filter value that is an object without a
text is read as empty (it was a PHP error).

## Statuses

The labels are what the code renders: `ConfigboxCommerceEnums::quoteStatus()` (`requested` =
`COMMERCE2_QUOTE_STATUS_REQUESTED` "Price requested", `sent` = `COMMERCE2_QUOTE_STATUS_SENT`
"Awaiting acceptance", `returned` = `COMMERCE2_QUOTE_STATUS_RETURNED` "Returned for changes") and
`ConfigboxCommerceEnums::quotePricingMode()` (`auto` = "Automatic pricing", `on_request` = "Manual
pricing"; the store setting is **Pricing of new quotes**, `quote_pricing_mode`).

| Status | Label | Means |
|---|---|---|
| `requested` | **Price requested** | Manual pricing: waits for the store's prices |
| `sent` | **Awaiting acceptance** | Prices are there (calculated or released); the buyer may accept |
| `returned` | **Returned for changes** (new) | The store sent it back with a message; the buyer may amend it |
| `declined` | **Declined** | Final. The buyer may only copy it into a new request |
| `expired` | **Expired** | Past its *Valid until* day (store time zone); cannot be accepted, only copied - set by `markExpiredQuotes()`, see [Quote validity](com_configbox_quote_validity.md) |
| `accepted`, `converted` | as before | |

`returned` is in `ConfigboxCommerceEnums::quoteStatus()`, so the REST `status` filter, the
storefront MCP `list_quotes` enum and the list filters accept it. `getAcceptBlocker()` refuses a
returned quote with "The store sent this quote back for changes. Amend it and ask for prices
again."

## Data (migration 3.8.190)

`#__cbx_quote`, new columns:

| Column | What |
|---|---|
| `requested_at` | When the buyer asked for prices - the last time, after an amendment. Set by `createFromCart()` for manual pricing (`markRequested()`); the migration fills it from `created_at` for existing `on_request` quotes. Null for automatic pricing |
| `revision` | 1 as raised, +1 per amendment (`SMALLINT UNSIGNED NOT NULL DEFAULT 1`) |
| `store_message` | What the store wrote to the buyer with a decline or return (max 5000 characters, `STORE_MESSAGE_MAX_LENGTH`) |
| `declined_at`, `declined_by_user_id` | When and by whom it was declined or returned (user id null from API/CLI) |
| `declined_in_back_office` | 1 when `declined_by_user_id` is a user of a back office with users of its own (Magento); the name is then looked up there (`PricerNames::getDeclinerName()`) |
| `internal_note`, `internal_note_updated_at`, `internal_note_updated_by_user_id` | The store's own note - see [The internal note](#the-internal-note) |
| `internal_note_in_back_office` | 1 when `internal_note_updated_by_user_id` is a user of a back office with users of its own (Magento, 3.8.963); see `PricerNames::getNoteWriterName()` |

`released_at` / `released_by_user_id` existed already. A release made by a person (back office,
pricing page, Approvals page) records them; a release by an API token, the CLI or test automation
acts for no person, so `released_by_user_id` stays empty.

`#__cbx_quote_revision` - what a quote was before each amendment: `quote_id` (FK, cascade),
`revision`, `lines_snapshot` (JSON of `projectLines()`), `total_net`, `currency`, `status`,
`store_message`, `declined_at`, `declined_by_user_id`, `declined_in_back_office`,
`requested_at`, `created_at`.

`#__cbx_carts.cbx_amends_quote_id` (old name `#__configbox_carts`) - set on a cart that amends a returned quote.

The migration also runs `ConfigboxSetupGroups::ensureAll()` (group, access level, permission); a
failure is logged to `upgrade_errors` instead of freezing updates and the setup checklist offers it
again. Nothing is carried over from Settings › Approvals: the old row for quotes waiting for prices
was never in a released version, so "Who prices requested quotes" starts at its default.

## Who may price

The right `quotes:price` ("Price quotes", see [permissions](com_configbox_permissions.md)).

- `mayPrice($userId)` - holds the right, or is named under Permissions › Who handles what for quotes that wait for
  prices. Full administrators always.
- `mayViewQuote($quote)` - the permission; a regional sales manager (RSM,
  `ConfigboxCommerce2ManagerScope::isRestricted()`) only for their own sales partners' quotes. An RSM
  never sees a direct customer's quote (no partner).
- `mayPriceQuote($quote)` - as `mayViewQuote()`. An RSM prices their own partners' quotes when their role holds
  `quotes:price`; on a host without roles the stored setting `manager_may_release_prices` decides. Without it they see
  the quotes but cannot release, return or decline them.

In the approvals model, `price_release` is the one store kind decided by the right `quotes:price` instead of
`customers:approve` (`getTypes()` `capability`, `mayDecideKind()`), and RSMs may decide it
(`getBlocker()` → `mayPriceQuote()`).

### Per platform

The right is the same on every platform; [permissions](com_configbox_permissions.md) §8 says how each one stores it. On
Magento, admin users price in the back office, by the right or named under Who handles what. Customers
do not price.

## Who is told

The first two are chosen under **Permissions › Who handles what**, the group in Settings › **Quotes** (all in the Commerce
settings store):

| Setting | Values |
|---|---|
| `quote_pricers_mode` - **Who prices requested quotes** | `manager` (default): the quote's sales partner's RSM, when their account may price (`mayPrice()`); otherwise - and for quotes without a sales partner - the chosen accounts. `accounts`: always the chosen accounts |
| `quote_pricers` - **People who price quotes** | JSON list of platform user ids. Since 3.8.285 a list with Add (any account of the site, searchable) and Remove - the shared `accountlist.php` partial of property type `quotepricers`. Being listed lets the account price (`mayPrice()`); `setAccountIds()` puts accounts added into the pricers' group and takes removed ones out where the store had put them |
| `website_group_pricers` - **Website group for quote pricing** | Joomla group / WordPress role of the role `pricers`, a searchable dropdown with the group tree; the note says it only decides who sees the pricing menu item; stored as system var `setup_platform_group_pricers` |

`getRecipients($quote)` resolves the people; `getManagerUserIdOfQuote()` reads the partner's
`regional_sales_manager_id` → `platform_user_id`. The RSM is chosen only when they hold the
right; otherwise the chosen accounts are told.

`ConfigboxApprovalRecipients::resolve('price_release')` now returns `getRecipients(null)` (the chosen
accounts); the list of who decides has no row for quotes.

## The request e-mail

`notifyRequested($quoteId)` - called by `createFromCart()` for a manual-pricing quote and again by
`amendFromCart()`; never throws (`tellPricers()`). Nothing is sent for automatic pricing or a quote
that no longer waits; with nobody to tell it logs a warning.

One e-mail per person, through `ConfigboxApprovalRecipients::notify()` - in the recipient's language
and time zone. `composeRequestMail()`: the store's letterhead frame (`ConfigboxMailHelper::frame()`),
subject "Quote `<number>` waits for your prices", the quote number, customer, sales partner with its
code, the RSM, the requested time, the lines (product, configuration code, quantity) and the button
**Set the prices** to the pricing page
(`index.php?option=com_configbox&view=quotepricing&layout=quote&id=N`, made absolute by
`getStorefrontUrl()`). A visitor who is not signed in goes through the sign-in and comes back to it.
What went to the mailer in a request is kept by `QuotePricingNotifications` (`getDispatched()`); the test
automation empties and reads it under the old name, `ConfigboxQuotePricing::$dispatched`, which the old
name's `notify...()` methods fill.

## The storefront pages - `view=quotepricing`

Controller `ConfigboxControllerQuotepricing`, view `views/quotepricing` (menu item type **Quotes
(pricing)**), `assets/css/quotepricing.css`. The setup checklist's menu step creates the item
(`ConfigboxSetupMenu`, key `quote_pricing`, title **Quotes**) with the access level **Quote
pricing**. Commerce off shows the area as unavailable; a visitor is sent to sign in; somebody
without the permission reads "This page is for the people who price quotes."

**The list** (`layout=default`) - every quote the reader may see, automatic and manual, newest
request first, 25 per page. Filters (`getFilterDefaults()`): **Pricing** (automatic / manual),
**From** (sales partners / direct customers / both), **Status**, **Customer or company**, **Sales
partner**, **Regional sales manager**, **Released by**, **Partner country**, requested and released
date ranges, net amount from-to, search by quote number or partner code, **Price requested only**
(`awaiting`), **Past their validity only** (`overdue`: status expired, or draft/sent with `valid_until`
before the store's today). A store adds filters of its own, and changes these, with classes in its
customization folder: [a filter of your own in the quote lists](../customization/com_configbox_back_office_documents.md#5-a-filter-of-your-own-in-the-quote-lists).
Columns: quote (with revision),
status, pricing, customer, sales partner (code), RSM, requested, released + by, net. An RSM sees
only their partners' quotes and no manager filter.

**One quote** (`layout=quote&id=N`) - `getDetail()`: badges (sales partner / direct customer
quote, pricing, revision), customer, sales partner, RSM, pricing group, commission and overage
(with "store rate" where not overridden); dates (created, changed, requested, released + by, valid
until, returned/declined + by) in the reader's time zone; the buyer's note; the store's message;
the lines with calculated and quoted unit price, line total and tax per rate; PDF buttons (for a
partner quote **PDF for the end customer** and **PDF for the sales partner**); a link to the back
office for those who may open it.

While the quote waits:

- **Release** - unit price per line (prefilled with the calculated price) and **Valid until**; the
  same form as the back office's. Since 3.8.205 the store's own line prices and a discount can also
  be saved without releasing (**Save prices**, `act=prices`), and later while the quote is open
  (`requested`, `draft`, `sent`) - see [Quote line prices](com_configbox_quote_line_prices.md).
- **Cannot price it as it is?** - **Message to the customer** (required), **Return for changes** or
  **Decline**.
- **Internal note** - always, with "Last changed ... by ...".
- **Earlier revisions** - each revision's lines, totals and the store's message then.

Acting is a POST to the quote page with `act` = `release` | `prices` | `decline` | `note` (+ `outcome`,
`store_message`, `unit_price[lineId]`, `discount_pct`, `valid_until`, `internal_note`), by XHR
(`configbox/xhrforms`, `cb_form_token`) or as a plain form. `act=pdf` (GET) sends the store's PDF.

## Deciding - release, return, decline

Every person-made answer goes through `ConfigboxApprovals::decide('price_release', $id, $approve,
$note, $options)` - lock, re-read, blocker check, first decision wins, `ConfigboxApprovalDecidedException`
for the second. Surfaces: the pricing page, the back-office quote (`quotes.releasePrices`,
`quotes.declineQuote`), the Approvals page.

- **Release** (`$approve`): `Commerce2QuoteService::release()` with `unit_prices`, `valid_until`,
  `reason` - unchanged; records `released_at`, `released_by_user_id`, fires
  `quote.prices_released` and mails the buyer (`notifyBuyerOfRelease()`, below).
- **Decline / return** (`!$approve`): `Commerce2QuoteService::decline($id, $message, $outcome,
  $userId)`, `outcome` = `declined` (`DECLINE_FINAL`, default) or `returned` (`DECLINE_RETURN`).
  The message is required (validation issue on `store_message`). It sets `status`,
  `store_message`, `declined_at`, `declined_by_user_id` (conditional on `status = 'requested'`),
  fires `quote.declined` / `quote.returned`, and mails the buyer (`notifyBuyerOfDecline()`).
- `getState()` reports both declined and returned as outcome `declined`, with `declined_at` /
  `declined_by_user_id`.

The REST actions (`release`, `decline`) go through `ConfigboxApprovals::decideAsAuthorisedCaller()`:
the same lock, re-read and "first decision wins" as `decide()`, without the person's permission check
(the token's scope was checked before the action runs). A second answer at the same time is refused
(`422`, "already answered") - pinned by QP-12.

The back-office tasks `quotes.releasePrices`, `quotes.declineQuote` and `quotes.saveInternalNote`
need a POST with the session's form token (`cb_form_token`, `ConfigboxFormTokenHelper`) and, for a
restricted regional sales manager, a quote of one of their own partners
(`ConfigboxCommerce2ManagerScope::getVisiblePartnerIds()`); otherwise they refuse with a message and
change nothing (QP-11). `declineQuote` follows the RSM switch `release_prices` like `releasePrices`.

**The buyer's e-mail** (`composeDeclineMail()`): letterhead frame, "Your quote `<n>` - please make a
few changes" (returned) or "Your quote request `<n>`" (declined), the store's message in a box, what
they can do next (amend / copy) and the button **Open the quote** to their quote page
(`getDocumentLinkForParty()`), in their language and time zone. The message also shows on their
quote page ("Message from `<store>`").

**The release e-mail** (`ConfigboxQuotePricing::notifyBuyerOfRelease()` / `composeReleaseMail()`,
since 3.8.225): sent by `Commerce2QuoteService::release()` itself, so every surface that releases
(pricing page, Approvals page, back office, REST, MCP) tells the buyer the same way. Letterhead frame,
"Your quote `<n>` has its prices", the net and gross totals in the quote's currency, **Valid until**
(a calendar day, shown as stored) and the button **Open the quote** (`getDocumentLinkForParty()`), to
the person who asked (`author_party_id`) - for a sales partner's quote the partner's person, who is
the buyer of the store's prices - in their language and time zone (`ConfigboxApprovalRecipients::notify()`).
Once per release: only a `requested` quote can be released, and saving prices without releasing them
sends nothing. Pinned by RJ-15.

## Amend and copy - the buyer's side

`Commerce2QuoteService::copyToCart($quoteId, $partyId, $amend)` puts the quote's lines into a **new
cart** of the visitor, each line configured as it was (answers no longer accepted fall back to
defaults; a product no longer offered is reported), in its quantity.

- **Copy** (any quote with lines, the only way on from an expired one): an ordinary cart - asking for a
  quote raises a new quote at today's prices, without the store's or the partner's prices, and under manual
  pricing waiting for prices again (QV-04).
- **Amend** (only `returned`): the cart gets `cbx_amends_quote_id`. The cart page shows "This cart
  amends quote `<n>`. Asking for a quote sends it to the store again as revision `<r>`."
  `createFromCart()` sees the mark and calls `amendFromCart()`: the current state goes into
  `#__cbx_quote_revision`, lines and tax rates are replaced by the cart's
  (`Commerce2FreezeService::appendToQuote()`), the quote is back to `requested` with `revision + 1`,
  a new `requested_at`, `valid_until`, `store_message`, `declined_*` cleared, and - since 3.8.230 - priced
  afresh: `discount_pct`, `cart_discount`, `total_discount` and `released_*` cleared before the lines are
  appended (the old cart discount was counted twice before), the cart is closed as
  that quote, `quote.requested` fires with `context.revision`, and the pricers are told again. A
  stale mark (the quote moved on) is dropped and the cart raises a new quote.

Buttons **Amend** and **Copy into a new quote** on the customer's and the partner's quote page
(`commerce2quotes.amendQuote` / `copyQuote`, document acts `amend` / `copy`, POST only). The page
also shows a sales partner / direct customer badge, the revision, the dates, the store's message
and the earlier revisions.

`getRevisions($quoteId)` - the earlier revisions, oldest first.

## The internal note

`ConfigboxQuotePricing::setInternalNote($id, $note, $byUserId)` - '' removes it; written with an
explicit `UPDATE` (Kenedo's `updateObject()` skips NULLs). Editable on the back-office quote
(`quotes.saveInternalNote`), on the pricing page (`act=note`) and through the REST action
`internal-note`.

**Where it never goes** - each enforced in code:

| Surface | How it is kept out |
|---|---|
| Customer and partner quote pages, storefront MCP, buyer mails, PDFs | `Commerce2QuoteService::projectQuote()` does not carry it |
| REST for a customer-bound token | `ConfigboxApiRepresentation::filter()` unsets `internalNote*` for every non-store viewer |
| Webhooks | `ConfigboxWebhookEvents::getResource()` unsets `internalNote*` for every subscriber |
| Orders | not copied when a quote becomes an order |

Pinned by QP-09.

## Back office

- **The quote** (`views/quote`): badge **Sales partner quote** / **Direct customer quote**,
  customer and partner details, **PDF for the end customer** and **PDF for the sales partner** for a
  partner quote, all dates, the store's message, the release form, **Or answer without prices**
  (message, **Return for changes**, **Decline**), the internal note form, earlier revisions.
- **The Quotes list** (`views/quotes`): a filter panel with the same filters as the storefront list
  (`qp[...]`, `qp_apply`, `qp_reset`), kept in the session (`cbx_quote_list_filters`) so paging and
  sorting keep them. The panel writes one input per filter (`QuoteListFilters::getPanelFilters()`), a
  store's included. `ConfigboxModelQuote::$listFilters` turns them into one `id IN (...)` condition
  (`getListCondition()`) for the list's reads only - opening a quote is never filtered. New list
  columns: **Prices requested**, **Prices released**, **Prices released by** (the name; the login is
  its tooltip).
- **The Approvals page**: a quote request item has **Release the calculated prices**, **Return for
  changes** and **Decline**; the message field reads "Message to the customer (needed to return or
  decline)". **Look at it in full** opens the pricing page, where prices can be changed.

## API, webhooks, MCP

**REST quote record** (`ConfigboxApiRepresentation`), new fields: `releasedBy` (name),
`requestedAt`, `revision`, `storeMessage`, `declinedAt`, `declinedById`, and for store viewers only
`internalNote`, `internalNoteUpdatedAt`, `internalNoteUpdatedById`.

**REST quote actions** (`/cbx-api/v1/commerce/quotes/{id}/...`, area `orders`):

| Action | Arguments |
|---|---|
| `POST {id}/decline` | `message` (required), `outcome` = `declined` (default) \| `returned` |
| `POST {id}/internal-note` | `note` ('' removes it) |

**`projectQuote()`** (storefront MCP, buyer pages), new keys: `requestedAt`, `revision`,
`storeMessage` and `declinedAt` (only while declined or returned), `mayAmend`.

**Webhooks:**

| Event | Fires when | `context` |
|---|---|---|
| `quote.declined` | the store declined a quote request for good | `message` |
| `quote.returned` | the store returned it for changes | `message` |
| `quote.requested` | also after an amendment (idempotency key part `requested-r<N>`) | `revision` |

**Storefront MCP:** `cbx_shop_amend_quote(quote_id)` - only for a `returned` quote: its lines go
into the cart and the cart is marked as amending it; `cbx_shop_request_quote` then sends the same
quote as the next revision. Everything in the cart goes in. Answer: as `revise_quote`, plus
`amends` (`quoteId`, `quoteNumber`, `nextRevision`, `storeMessage`) and `next`. A declined quote
starts over with `cbx_shop_revise_quote`. Scope `shop:manage`, customer-bound token; withheld
where `request_quote` is. Agent log sentence: "Put the lines of quote {quote} into the cart to
amend it". (The tool refuses while the cart holds anything, so the revision is exactly the quote's lines plus what the assistant then changes.)

## Setup checklist

| Key | When |
|---|---|
| `quote-pricers` | Commerce on, quotes can wait for prices, and **People who price quotes** names nobody - link to Permissions › Who handles what |
| `platform-groups` | also covers the group and access level **Quote pricing** |
| `menu-items` | also covers the **Quotes** pricing page |

## Tests

`tests/specs/frontend/quote-pricing.spec.ts` (QP-01 … QP-13), through the testautomation task
`quotePricingProbe` (`action` = `settings`, `seed`, `decide`, `note`, `amend`, `copy`, `find`,
`access`):

| Id | Pins |
|---|---|
| QP-01 | group, access level and permission; the picker offers holders only |
| QP-02 | a request tells the RSM or the chosen accounts, with the framed e-mail |
| QP-03 | the e-mail button survives the sign-in and opens a complete pricing page |
| QP-04 | releasing on the pricing page records who and when; first decision wins |
| QP-05 | list filters; an RSM sees their own partners only |
| QP-06 | back office: the From filter splits sales partners from direct customers |
| QP-07 | return for changes: the message by e-mail and on the buyer's quote |
| QP-08 | amend keeps the number and the history; a declined quote can be copied |
| QP-09 | the internal note never reaches the buyer (pages, documents, MCP, `/v1/my` with customer and partner keys) |
| QP-10 | the Approvals page can return a quote request |
| QP-11 | back-office answers need the form token; an RSM answers their own partners' quotes only |
| QP-12 | two REST answers at once: exactly one wins; `quote.returned` / `quote.declined` webhooks without the note |
| QP-13 | MCP `cbx_shop_amend_quote` then `cbx_shop_request_quote`: same number, revision 2 |

## Proposal: reminders and escalation

> **Not built.** A proposal for a later version.

A quote can wait unnoticed when the person told is away. A CLI command run by cron, for example
`configbox:quotes:remind`, could:

1. **Remind** the people told (`getRecipients()`) once a quote has waited `quote_pricing_remind_hours`
   (for example 24) without a decision - the same e-mail, marked as a reminder.
2. **Escalate** to the chosen accounts (`quote_pricers`) after `quote_pricing_escalate_hours` (for
   example 72), when the RSM was the one told.
3. Remember what was sent per quote and revision (a column such as `reminded_at` / `escalated_at`,
   cleared by `amendFromCart()`), so each step happens once.

It would run under `schedule-the-recurring-scripts`, use `requested_at` as the clock, and do nothing
for automatic pricing. The pricing list's **Price requested only** filter already shows the
backlog.

## Related

- [Approvals](com_configbox_approvals.md) - the model `price_release` is a kind of
- [Regional manager scope](com_configbox_regional_manager_scope.md) - `release_prices` and the
  visible partners
- [Commerce API](com_configbox_commerce_api.md), [Webhooks](com_configbox_webhooks.md),
  [Storefront MCP](com_configbox_storefront_mcp.md)
