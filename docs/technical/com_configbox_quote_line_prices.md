# Quote line prices in three layers, and the quote discount

> **Since:** 3.8.205 · **Code:** `src/Pricing/LinePrices/` (the services below; `ConfigboxLinePrices` in
> `helpers/lineprices.php` forwards to them), `helpers/commerce2commission.php`,
> `helpers/documentdiscount.php`, `helpers/commerce2quote.php` (`release()`), `classes/ConfigboxApiRepresentation.php`
> · **Specs:** `tests/specs/api/quote-line-prices.spec.ts` (LP-01..16), `tests/specs/api/quote-validity.spec.ts`
> · **Changed in 3.8.230 (job AS):** own prices below list warned, partners floored at the list price, quoted
> prices hold (lower only), the store's discount passed through to the partner's customer - see
> [Quote validity](com_configbox_quote_validity.md)

## The classes

Since CBX 4.2 the code is six services in `src/Pricing/LinePrices/` (namespace
`Rovexo\CbxCore\Pricing\LinePrices`). `ConfigboxLinePrices` keeps every method and constant it had and
forwards to them, so the old names in this guide and in a store's own code keep working
(`docs/internal/modernization/old-and-new-names.md` has each one). New code asks for the service:
`Cbx::get(StoreLinePrices::class)->set(...)`.

| Service | What it does | `ConfigboxLinePrices` methods it answers |
|---|---|---|
| `LinePricePermissions` | Who may set which price: the two settings, the rule of a sales partner, why somebody may not price a quote | `staffMaySetPrices()`, `storeLetsPartnersChangePrices()`, `normalise()`, `getChoices()`, `getRuleLabels()`, `resolvePartnerRule()`, `partnerMayChangePrices()`, `flushCache()` (`forget()`), `getPartnerRefusal()`, `getStaffBlocker()`, `getQuotedPricesHoldText()` |
| `StoreLinePrices` | The store's own price of a line: checks what was entered, sets it, gives the quote's figures afterwards | `setStorePrices()` (`set()`), `applyStorePrice()` (`apply()`), `getPriceProblem()`, `fieldName()`, `figures()` (`getFigures()`) |
| `LinePriceTotals` | What follows on the quote or order once prices changed: list totals, totals, the partner's earnings | `afterPricesChanged()` (`refresh()`), `refreshListTotals()` |
| `LinePriceLayers` | The list, approver and partner price of a line, and who reads a document | `viewerOf()`, `lineLayer()` (`getLayer()`), `customerLayer()` (`getCustomerLayer()`), `projectLayers()` (`project()`), `taxOf()` |
| `BelowListPrices` | The lines the store priced below their list price, and the warning | `getBelowListLines()` (`getLines()`), `describeBelowList()` (`describe()`), `getBelowListWarning()` (`getWarning()`) |
| `PartnerCustomerPrices` | A sales partner's document as its customer sees it | `customerCopy()` (`getCopy()`), `customerPricedRows()` (`getRows()`), `atCustomerPrices()` (`project()`) |

A store changes one of them with a class of its own that extends it
([Service classes](../customization/com_configbox_service_classes.md)); the old names then use the store's
class as well. After the store's prices were saved the event `onConfigboxCommerceQuotePricesSaved` fires
with the quote's id, the ids of the lines that changed and the account that saved them.

## What it is

A quote line can carry three prices:

| Layer | What it is | Unit | Line net / tax / gross | Who and when |
|---|---|---|---|---|
| **list** | What the product's pricing calculated when the line was frozen. Never overwritten. | `unit_price_net` | `list_line_net`, `list_tax_amount`, `list_line_gross` | - |
| **approver** | The store's own price, set by a pricer, an approver or a back-office user. | `price_override_net` | `approver_line_net`, `approver_tax_amount`, `approver_line_gross` | `approver_price_by_user_id`, `approver_price_in_back_office`, `approver_price_at` |
| **partner** | What a sales partner charges its customer. | `partner_unit_price_net` (as entered) | `partner_line_net`, `partner_tax_amount`, `partner_line_gross` | `partner_price_by_party_id`, `partner_price_at` |

`approver_price_in_back_office` (3.8.963) is 1 when the id is a user of a back office with users of its own (Magento's
admin). `PricerNames::getLinePricerName($line)` looks the name up where the id belongs; a template never looks up the
id itself.

**What the store charges** - the price of a direct customer, the *buy price* of a sales partner - is the
approver price where one is set, else the list price. It stays where it always was: `line_total_net`,
`taxable_amount`, `tax_amount` and the line's frozen tax-rate row. Every reader of those (the totals, the
tax per rate, `ConfigboxDocumentDiscount`, the quote-to-order conversion, the invoice, the mandate check on
accept, the commission) works unchanged. The layers next to them are what each reader is shown and the
record of who changed what.

Document level (`cbx_quote` and `cbx_order`): `list_total_net/tax/gross` (the lines at list prices, before any
discount), `partner_total_tax/gross` next to the existing `partner_total_net`, `cart_discount` and
`discount_pct` (the order copies the quote's).

An order line is a verbatim copy of its quote line (`Commerce2ConvertService::copyRow`), so it carries the
layers; the new header columns are named in `orderFromQuote()`. `ConfigboxDocumentCurrency::LINE_MONEY` /
`DOC_MONEY` scale them with the document's currency, and `scaleLines()` works each layer's tax out again
from its net.

## Survey: how a line's price flowed before 3.8.205

1. **Engine → cart.** The configurator calculates; the cart position carries `baseTotalUnreducedNet/Tax`
   (for its quantity) and the customer group's discount (`baseTotalDiscountNet`).
2. **Freeze** (`Commerce2FreezeService::writeLines`). `positionNet()` is THE place a frozen net is read -
   the Magento host price hooks in there (`ConfigboxPrices::withHostProductPrice` in `pickPositions`).
   `lineTax()` taxes the line by the document's customer (`ConfigboxTaxTreatment`). The cart's discount
   becomes the document's (`ConfigboxDocumentDiscount::apply`, split per rate by net share). The commission
   and overage percentages are frozen onto the lines (`Commerce2CommissionService::applyToDocument`).
3. **Release** (`Commerce2QuoteService::release`, through `ConfigboxApprovals::decide()`): a unit price per
   line becomes `price_override_net`; `line_total_net`/`tax_amount` were overwritten with it - the list
   *unit* survived, the list *totals* did not. Only on a `requested` quote; no setting.
4. **Partner copy.** The partner entered `partner_unit_price_net` (`setCustomerPrices`, always allowed, never
   below the store's price); `Commerce2QuoteDocument::atCustomerPrices` computed the customer copy on the fly
   (`max(partner, store)`, tax at the line's rate, no discount).
5. **Order / invoice / PDF / API / webhooks / MCP** read `line_total_net` and `effectiveUnitNet()`. The REST
   representation already carried `priceOverridden`, `overrideReason` and `partner`.
6. **Overage / commission.** Overage = `max(0, partner - effectiveUnitNet) x qty x overage_pct`; commission =
   `line_total_net x commission_pct` (the store's price, before the document discount). Kept as they were -
   with the approver price in `effectiveUnitNet()` the overage already counts from the approver price.
7. **`cbx_quote.discount_pct`** was stored and applied nowhere.
8. **Gaps:** staff could not change prices of a quote that was not `requested`; no tax/gross/who/when
   per layer.

## Who may set which

**The store's own price** (`LinePricePermissions::getStaffBlocker()` / `StoreLinePrices::set()`; before 4.2
`ConfigboxLinePrices::getStaffBlocker()` / `setStorePrices()`):
- the store setting `quote_own_line_prices` (Settings › Quotes, default on);
- an open quote: `requested`, `draft` or `sent`, not converted; on `draft` / `sent` (the buyer has the
  prices, `QUOTED_STATUSES`) only lower prices or a higher discount - the quoted prices hold until the quote
  expires (`getQuotedPricesHoldText()`, 422);
- storefront pricing page: the permission "Price quotes" (`ConfigboxQuotePricing::mayPriceQuote`, which
  narrows a regional sales manager to their partners and the "release prices" switch);
- back office: anybody who reaches the quote (`controller=quotes`, task `setLinePrices`); a regional sales
  manager only for their own partners and while "Regional sales managers may: release prices" is on.
- `release()` refuses a changed unit price while the setting is off (it releases at the list prices).
- The service re-checks the setting and the state, so REST (`POST /commerce/quotes/{id}/line-prices`), the CLI
  and the pages cannot skip them.

**The partner's price** (`LinePricePermissions::resolvePartnerRule()`): the store setting
`partner_line_prices` (Settings › Sales partners, default on), then the partner company's customer group
(`#__cbx_groups.partner_line_prices` (old name `#__configbox_groups`)), then the partner company (`#__cbx_company.partner_line_prices`);
`inherit` / `allow` / `deny`, the most specific level that is not `inherit` decides - the same pattern as
AI agent use. The group read is the partner COMPANY's group, as for the commission. Refused in
`Commerce2CommissionService::setCustomerPrices()` with `ConfigboxLinePricesDeniedException` (a
`KenedoValidationException`): the partner page hides the fields and says why, the MCP tool
`cbx_shop_set_customer_prices` answers with the same sentence.

## Rules

- **No negative prices**, at most 999 999 999 999 per unit, a comma counts as the decimal point.
- **Approver below list:** allowed to approvers, not to sales partners, with a warning on
  save. The save happens; its answer is the warning (`getBelowListWarning()`: "Saved - note that these prices
  are below the list price: {product}: € 75.00 instead of € 100.00 - € 25.00 less per piece, € 25.00 less on
  the line", a `warning` message in the back office), and the pricing page and the back-office quote show the box
  **Below the list price** (`getBelowListLines()` / `describeBelowList()`) while any line is below it. The line
  keeps its marker "Own price, below the list price". `figures()['belowList']` and the staff REST layers
  (`prices.approver.belowList`, `belowListBy` per unit) carry the same.
- **The list price sent back** (or an empty value) takes the store's own price off: the line is at its list
  price again - written with explicit SQL, `updateObject()` skips NULLs.
- **Partner below the list price: refused** (since 3.8.230). The floor is
  `Commerce2CommissionService::getCustomerPriceFloor()` = the list price, or the buy price where that is
  higher (below it the overage would turn negative). Refused with "Your price to the customer cannot be below
  the list price (100.00 EUR)." (or "... below our price to you ...") on the page (`data-min` /
  `data-msg-min`, the placeholder), over MCP `cbx_shop_set_customer_prices` (`KenedoValidationException`
  issues per line field) and wherever `setCustomerPrices()` is called. Where the store's price is below the
  list price the partner page says "Our price to you is below the list price. Your customer pays at least the
  list price (...)" - the partner keeps the difference.
- **A store price raised above the partner's** cannot happen any more: the buyer's prices only go down, and a
  new pricing is a copy without partner prices. The `max(partner, buy)` clamp in `applyToDocument()` stays as
  a guard for documents from before; the note "Our price was raised above yours" is gone.
- **Tax per layer** is stored (net x the line's frozen rate; none on a line without tax). Stored rather than
  derived because the per-rate breakdowns of the customer copy and the audit need the figure that was shown,
  and because a later change of a rate must not rewrite what a layer said. The partner layer uses the
  store's rate - where the partner invoices its customer under other rules (another country), its own
  invoice decides, not this figure.

## Overage and commission (unchanged rules, spelled out)

- buy price = approver price, else list price (`Commerce2QuoteService::effectiveUnitNet()`);
- overage = max(0, partner - buy) x quantity x overage share;
- commission = buy price x quantity x commission percentage (the line's `line_total_net`), before the
  document discount.

Example (LP-03): list L, approver 900, partner 1100, 2 pieces, commission 10 %, overage share 20 % → overage
(1100 - 900) x 2 x 20 % = **80**, commission 900 x 2 x 10 % = **180**. Released at 850 afterwards (LP-07) the
overage is (1100 - 850) x 2 x 20 % = 100.

## The quote discount

`cbx_quote.total_discount` = `cart_discount` (the customer-group discount the cart carried, a fixed amount,
frozen at the freeze and added to by `appendToQuote`) + `discount_pct` % of the lines' net after their prices
(`ConfigboxDocumentDiscount::amountFor()`). `reapply()` works it out again after every change of prices, so
a percentage follows new prices; the result is split over the tax rates by net share (AJ's
`ConfigboxDiscountSplit`). Staff set `discount_pct` on the pricing page, the back-office quote (with the line
prices, or the record's own field) and over REST (`line-prices` with `discountPercent`) - under the same
setting and state as the line prices. The order copies `cart_discount` and `discount_pct`.

The rule: starting with the cart, discounts apply everywhere; the configurator shows none yet.

**The partner's customer copy passes the discount on** (the customer sees the discount). `PartnerCustomerPrices::getCopy()`
(`ConfigboxLinePrices::customerCopy()`) - the one place for the pages (`customerPricedRows()`), the projections (`atCustomerPrices()`: storefront MCP,
the buyer PDF, the order PDF, `projectQuoteForParty()`) and REST / `/v1/my` (`atPartnerCustomerPrices()`):
the customer's lines (partner price, else the store's), discount = the customer-group part (`cart_discount`,
frozen as an amount) as the **same share** of the customer's lines that it was of the lines at list prices
(`cart_discount / list_total_net` - a 10 % group discount is 10 % for the customer; an amount tier is scaled
the same way) + `discount_pct` % of the customer's lines' net (same percentage), capped, split over the rates by
`ConfigboxDocumentDiscount::shares()`; totals, tax per rate (after the discount) and `discountByRate` from
there; `discountPercent` kept. A document from before 3.8.205 without `cart_discount` passes its
`total_discount` on as an amount. LP-17: list 100 x 2, a 10 % group discount (cart_discount 20), partner
150 → the customer: 300, discount 30, net 270.

Example (LP-09, LP-11, LP-13): store 850 × 2 at 19 % and 100 at 7 %, partner 1100, 10 % on the quote → the
partner pays 1800 − 180 = 1620 net; its customer: subtotal 2300, discount 230 (220 on 19 %, 10 on 7 %), net
2070, tax 376.20 + 6.30, gross 2452.50. The partner's earnings do **not** change with it: overage
(1100 − 850) × 2 × 20 % = 100 and commission on the buy price, both before any discount - the rule as
defined. (The partner's real margin after passing 10 % on is 2070 − 1620 = 450 = 500 × 90 %; the overage
share is still taken from the undiscounted difference. Kept as defined.)

Quotes that carried a `discount_pct` before 3.8.205 keep their totals; the migration logs their numbers, and
the percentage applies from their next change of prices on.

## Who sees which

`LinePriceLayers::viewerOf($doc, $partyId)` (`ConfigboxLinePrices::viewerOf()`):

| Reader | Sees | Where it is decided |
|---|---|---|
| staff (back office, pricing page, store tokens, webhooks) | all three layers (`lines[].prices`, `listTotal`) | `ConfigboxApiRepresentation::lines()`; `filter()` takes them off for everybody else |
| the sales partner that raised it | the store's price (its buy price), its own price and its earnings | partner page, MCP `cbx_shop_get_quote` (+ `earnings`), `/v1/my` |
| the partner's customer | the partner's price, else the store's; the store's discount to the partner passed on; no per-selection prices | `Commerce2QuoteService::projectQuoteForParty()`, the storefront quote page (`applyCustomerPrices()`), MCP `getQuote`, the buyer PDF (`Commerce2QuoteDocument::getView` switches to the customer copy), REST `filterDocument()` |
| a direct customer | the store's price | everywhere |

Buyers never get `priceOverridden`, `overrideReason`, `prices` or `listTotal`, and a line with a store price
shows no per-selection prices (`Commerce2QuoteService::projectLines`) - the selections are the list price's
composition. The advisor's price gate is untouched: it reads no quote layers.

## Migration 3.8.205

Adds the columns (one `ALTER` per table), the two `partner_line_prices` columns (`inherit` default), and
backfills rows whose `list_line_net` is NULL: the list layer from `unit_price_net x quantity` where a store
price was set (the release overwrote the totals), else from the line's totals; the approver layer where
`price_override_net` is set (who and when from the quote's release - **existing released overrides ARE
approver prices**; a release without changes made none); the partner layer at `max(partner, store)`;
`cart_discount = total_discount`. No total of an existing document changes. Idempotent.

## Surfaces

| Surface | What |
|---|---|
| Settings › Quotes | *Approvers and staff may set their own line prices* (`quote_own_line_prices`, position 495) |
| Settings › Sales partners | *Sales partners may change prices for their customers* (`partner_line_prices`, 796) |
| Customer group | *Sales partners may change prices for their customers* (1360, permissions group) |
| Company (sales partner) | *May change prices for its customers* (4430, prices and conditions; RSM switch "conditions") |
| Pricing page (storefront Quotes) | list price column, unit price field + "Back to the list price", discount %, *Save prices* (act `prices`) and *Release prices* - xhrforms, busy button, the view re-rendered with the server's totals per rate |
| Back-office quote | the same table and fields, *Save prices* (task `setLinePrices`) or the release |
| REST | `POST /commerce/quotes/{id}/line-prices` {unitPrices, discountPercent, reason}; `lines[].prices`, `listTotal`, `partner.partnerTotalTax/Gross`, order `discountPercent` |
| Webhooks | `quote.updated` with the changed fields (`ConfigboxWebhookEvents::diff`) when prices or the discount change. Subscriptions are the store's own (`#__cbx_webhooks` (old name `#__configbox_webhooks`) has no owner), so payloads carry the layers like a store token. |
| Orders for the partner's customer | the MCP order (`getOrder`), the storefront order page and the order confirmation PDF switch to the partner's prices like the quote; that PDF is then addressed to the customer, not to the partner. |
| The invoice of a partner order | Commerce 2 has no invoice document of its own - `ConfigboxInvoiceDocument` renders classic-checkout orders only, which have no layers. The store's document for a Commerce 2 order is its order confirmation: the store sells to the sales partner, so its own copy is addressed to the sales partner (its company, with the customer under "For customer") and carries the store's price - the partner's buy price - and the store's discount to it (LP-14). What the partner invoices its customer is the partner's business. |

Totals on the pricing page and the back-office quote are worked out by the server when the prices are
saved (the pricing page re-renders in place); they do not change while typing.
