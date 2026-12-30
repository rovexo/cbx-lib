# Quote validity - quoted prices hold until the date, then a copy

> **Audience:** developers · **Since:** 3.8.230 · **Last reviewed:** 2026-12-13
> **Code:** `helpers/commerce2quote.php` (`Commerce2QuoteService`), `src/Pricing/LinePrices/StoreLinePrices.php`
> (`set()`; `ConfigboxLinePrices::setStorePrices()` forwards to it), `src/Store/Models/CleanupModel.php` · **Specs:** `tests/specs/api/quote-validity.spec.ts` (QV-01..09),
> `tests/specs/api/quote-line-prices.spec.ts` (LP-10)

The rule: "Quotes have an expiry date and the quoted prices are honored until then. If
acceptance happened before expiry, the price won't get recalculated. If the quote expired, it cannot be
accepted anymore, but must be copied and that recalculates prices and drops any approver's pricing. Pricing
must be requested fresh and the process starts again."

## The day

`cbx_quote.valid_until` is a DATE. It is a calendar day in the **store's time zone**
(`ConfigboxTimeZoneHelper::getStoreZoneName()` - Settings › Time zones, else the website's zone): the quote
is valid through the end of that day there. `Commerce2QuoteService::storeToday()` is "today" on that
calendar; `defaultValidUntil()` = store today + `quote_validity_days` (default 30). Both replace the UTC
dates the code used before (`getFormattedOnly('now', 'Y-m-d')`, which is UTC):

| Where | Uses |
|---|---|
| `createFromCart()` (automatic pricing) | `defaultValidUntil()` |
| `release()` - default and "in the past" check | `defaultValidUntil()`, `storeToday()` |
| `hasExpired()` | `valid_until < storeToday()` |
| `getQuotesOpenForLines()` | `valid_until >= storeToday()` |
| Pricing list filter "Past their validity only" (`ConfigboxQuotePricing::find`) | `status = 'expired' OR (draft/sent AND valid_until < storeToday())` |
| Dashboard Commerce panel "overdue" | `storeToday()` |

Decision: the store's zone, not the buyer's - one deadline per quote, the same for the store, the partner
and the customer, and the one the store states on its documents.

## Before the date

- `accept()` → `Commerce2ConvertService::convert()` copies the frozen quote rows verbatim; nothing is
  re-priced (that was so already - QV-03 pins it with a catalogue price change between release and accept).
- **Prices the buyer has hold** - `LinePricePermissions::QUOTED_STATUSES` (also `ConfigboxLinePrices::QUOTED_STATUSES`; `draft`: automatic pricing, `sent`:
  after the release). `setStorePrices()` refuses a change that would raise a line's store price
  (`effectiveUnitNet()`; also "back to the list price" from below it) or lower `discount_pct`
  (`getQuotedPricesHoldText()`, 422 over REST). Lowering and raising the discount stay possible. While the
  quote is `requested` the store prices freely. (QV-06)

## After the date

`getAcceptBlocker()` refuses when `status = 'expired'` or `hasExpired()`, unless `acceptedBeforeExpiry()`:
`getExpiredSentence()` - "This quote expired on {date} and can no longer be accepted. Copy it into a new
quote - its prices are then worked out again." Every acceptance goes through `accept()` →
`getAcceptBlocker()`: the storefront and partner pages (`commerce2quotes.acceptQuote`), the storefront MCP
(`cbx_shop_accept_quote`, which adds "Next: cbx_shop_revise_quote ..."; `cbx_shop_place_order` with a quote),
the agent commerce protocols (ACP/UCP finish through the storefront service), PunchOut purchase-order
matching (`ConfigboxPunchoutOrder`), the buyer's approver (`ConfigboxCommerce2Mandate::decide()`) and the
store's approval of an agent order (`ConfigboxAgentAccess::decideStoreApproval()`).

**Accepted in time, approved later** - `acceptedBeforeExpiry($quote)`: the buyer asked to order within the
validity and it only waits for an approval - `approval_status` pending/approved with `approval_requested_at`
on or before the day (store zone), or `store_approval_status` pending/approved with
`store_approval_requested_at` likewise. Such a quote is not expired: the approval converts it at the quoted
prices. A purchase order or a person accepting on their own counts at the moment it arrives. (QV-05)

**The status** - `markExpiredQuotes()` sets `status = 'expired'` (and touches the modification times) on
draft/sent quotes past their date that no in-time acceptance waits on, once per request. It runs before
quotes are listed or shown - REST `listIds('quote')`, MCP `cbx_shop_list_quotes`, the customer and partner
areas, the pricing pages, the back-office list and quote, the RSM home, the dashboard panel - and in the
scheduled cleanup (`ConfigboxModelCleanup::markExpiredQuotes()`). So every status filter (`status=expired`)
and count is right without a computed condition in each query. `accept()` still marks a quote it refuses.

**Shown** - `isExpired()`; `projectQuote()['expired']`, REST `expired`; badge **Expired on {date}**
(`COMMERCE2_QUOTE_EXPIRED_ON`) on the storefront quote page (`.commerce2-quote-expired-badge`, the refusal
as an `alert-warning`, **Copy into a new quote** as the primary button), the back-office quote
(`.cb-quote-expired-badge`) and the pricing page (in place of the status badge); the quote PDF's footer says
"This quote expired on {date} and can no longer be accepted ..." instead of "valid until". Lists show the
status label "Expired" with their Valid until column; MCP `cbx_shop_list_quotes` rows carry `expired`.

## Copy and amend

**Copy** (`copyToCart()` + a quote from that cart - `commerce2quotes.copyQuote`, MCP `cbx_shop_revise_quote`):
the lines go into a new cart with their configurations; the cart prices them from the catalogue and the
engine; `createFromCart()` makes a new quote. Nothing of the old quote's prices comes along - no
`price_override_net`, no `partner_unit_price_net`, no `discount_pct`, not released; under manual pricing it
is `requested` and `tellPricers()` mails the people who price. This was already so; QV-04 pins it.

**Amend** (`amendFromCart()`, only a `returned` quote): same number, next revision, lines replaced from the
cart (so approver and partner line prices go with the old lines). Since 3.8.230 it also clears
`discount_pct`, `cart_discount`, `total_discount`, `released_at/_by` before `appendToQuote()` - which ADDS
the new cart's discount to the quote's `cart_discount`, so an amended quote counted its cart discount twice
before. (QV-07)

## The partner overage rule

Job AO's rule "a store price raised above the partner's after the partner priced: the customer pays the
store's price, overage 0" can no longer arise: the store's price of a quote the buyer has only goes down,
partners price only quotes the buyer has, and a new pricing is a copy without partner prices. The
`max(buy, partner)` clamp in `Commerce2CommissionService::applyToDocument()` stays only as a guard for
documents from before; the page note "Our price was raised above yours" is gone.

## Not done

- `valid_until` stays editable on the back-office quote record: staff can move the date of an expired
  quote forward; the status stays `expired` (and the badge then names the new date). Whether extending an
  offer after its expiry should reopen it is not decided.
- An ACP/UCP client gets the MCP sentence "Next: cbx_shop_revise_quote ..." in the refusal text (the
  protocols finish through `cbx_shop_accept_quote`).
- The expiry sweep writes on reads (lists, pages, REST GET) and touches `updated_at`.
- Not spec'd: the PunchOut purchase order for an expired quote (it goes through the same `accept()`).

- No `quote.expired` webhook: the status change touches `updated_at`, so polling clients see it; a webhook
  event could follow.
- The back-office **Back to the list price** button is still offered on a quote the buyer has; the save
  then answers with the refusal.
