# com_configbox — tax treatment: who pays VAT (ConfigboxTaxTreatment)

**One helper decides whether a customer pays VAT and why, and every channel asks it** — product and
cart prices, the classic checkout and its orders, delivery and payment fees, Commerce 2 quotes and
orders, the storefront MCP / ACP price answers (they price through the same cart code) and the
documents that print the exemption note. `helpers/taxtreatment.php`, class `ConfigboxTaxTreatment`,
since 3.8.180.

The *rate* is still found as before (tax class → city / county / state / country rate → class
default, the most specific place with a rate wins and nothing is added, `ConfigboxPrices::getTaxRateForPlace()`); this helper only decides whether there is VAT at
all and records the reason. (A state's rate never applied until 4.0.x: `getTaxRateForPlace()` looked it
up under a key the tax-rate cache never writes.) A Commerce document is taxed for its delivery address's
state where the address names one the store knows - its `subdivision_code` matched to
`#__configbox_states.iso_code` within the country, written `US-CA` or `CA`
(`Commerce2FreezeService::stateIdForSubdivision()`, carried as `deliveryStateId` on the treatment
`documentTreatment()` builds). Under the EU rules the class's state rate replaces the country's; in a
store outside the EU the place rate replaces the cart's own tax. A state the store does not know changes
nothing.

## 1. The rules (seller in an EU member state, supplies of goods)

The seller's country is the store's company country (**Store Information**, `configbox_shopdata.country_id`).
The country that decides is the **delivery** country (the billing country when there is none).

| Kind | When | VAT | Legal basis |
|---|---|---|---|
| `domestic` | delivered in the seller's country - VAT ID or not | charged | place of supply where the goods are (Art. 32 Directive 2006/112/EC); no exemption applies inside one member state |
| `intra_eu_exempt` | delivered to another member state, buyer has a well-formed VAT ID whose prefix is the buyer's (billing) country, and that is not the seller's | not charged; note + both VAT IDs on the documents | Art. 138(1) Directive 2006/112/EC (exempt intra-Community supply); Art. 226(4) and (11) - invoice shows the buyer's VAT ID and the reference to the exemption |
| `export_exempt` | delivered outside the EU (CH, NO, GB except Northern Ireland, US ...), VAT ID or not | not charged; export note | Art. 146(1)(a) Directive 2006/112/EC |
| `standard` | delivered to another member state, no usable VAT ID (a consumer, a malformed ID, an ID of another country) | charged | Art. 32 / 33 Directive 2006/112/EC; for distance sales above the EUR 10,000 EU-wide threshold the destination rate (Art. 33(a), Art. 59c) - see §5 |
| `exempt` | store outside the EU (or without a company country), or a classic order from before 3.8.180, exempt by the country flags | not charged | the store's own country settings |

**A store outside the EU** reads the countries' flags (`isVatFreeByFlags()`), with one rule on top: a
VAT ID exempts nobody whose goods are delivered in the store's own country. The price rule always said
so; until 4.0.1 the order rule did not, so a Swiss company with a VAT number saw a Swiss store's prices
with tax and got the classic order, and the fees of a Commerce quote, without. A home country flagged
**VAT free** stays tax-free - and the shipped list flags nearly every country outside the EU, so such a
store has to turn the flag off for its own country to charge tax at home. An order that was placed as
`exempt` keeps that when its address is stored again (`recordForOrder()`).

- **EU membership** comes from `ConfigboxTaxTreatment::EU_COUNTRIES` (the 27 ISO codes plus `XI`), not
  from the countries' `in_eu_vat_area` / `vat_free` flags: the shipped country list has those wrong
  (Germany outside, Switzerland, Norway and the UK inside, Greece and Croatia "VAT free").
- **Northern Ireland**: under the Windsor Framework (formerly the Protocol on Ireland/Northern
  Ireland, Art. 8) EU VAT rules for goods apply there; NI traders carry `XI` VAT IDs. A `GB` address
  with a `BT` postcode is treated as `XI`; a country row with code `XI` works too.
- **Greece** issues VAT IDs with the prefix `EL` (ISO code GR) - `vatPrefixForCountry()`.
- **VAT ID shape**: `isWellFormedVatId()` checks the prefix and the per-country pattern (as published
  for VIES). This runs on every price, so it never calls VIES.

## 2. VIES

ConfigBox already checks a VAT ID against VIES when a customer saves it
(`ConfigboxUserHelper::checkVatIn()`, called from `ConfigboxModelCustomers` validation for a non-empty
`vat_number`, against the **billing** country). It **fails open**: no SOAP extension, the service down,
any fault - the ID is accepted and a warning logged. That is kept (an unreachable VIES must not stop
a checkout); the result is not stored. 3.8.180 fixed one bug there: Greece was sent as `GR`, which
VIES rejects, so every Greek ID fell into the fail-open path; it now sends `EL`.

Not built: storing the VIES result / consultation number, re-checking at order time, using
`cbx_address.tax_id_validation_status`. Proposed as a follow-up.

## 3. API

Every method returns the same object:

| Field | |
|---|---|
| `kind` | `domestic` · `intra_eu_exempt` · `export_exempt` · `standard` · `exempt` |
| `exempt` | true for the three VAT-free kinds |
| `label` | the kind in words, for the back office (`TAX_TREATMENT_*`) |
| `noteKey` / `note` | the exemption note documents print (`TAX_TREATMENT_NOTE_INTRA_EU`, `TAX_TREATMENT_NOTE_EXPORT`), `''` where none is due |
| `buyerVatId` | the customer's VAT ID, normalized |
| `sellerVatId` | the store's VAT ID (`shopuid`) |
| `deliveryCountryCode`, `storeCountryCode` | ISO codes (`XI` for Northern Ireland) |
| `euRules` | whether the EU rules applied |

| Method | For |
|---|---|
| `forCustomer($userRecord, $storeId = null, $orderId = null)` | a customer or order address as it is now - the cart, Commerce 2 freeze |
| `forPlace($countryId, $vatId)` | the price path when only the delivery country and VAT ID are known |
| `forOrder($orderId)` | a classic order as placed: the recorded `tax_treatment`; NULL (orders before 3.8.180) → the old rule |
| `recordForOrder($orderId, $orderAddress)` | decides and stores a classic order's treatment; called by `ConfigboxUserHelper::setOrderAddress()` |
| `forQuote($quoteId)` / `forSalesOrder($orderId)` | a Commerce 2 document as frozen (`cbx_quote.tax_treatment` / `cbx_order.tax_treatment`; VAT ID from the address snapshots, else the customer party's `tax_id`). Documents frozen before 3.8.180: `kind` `''`, empty label - the back office shows no line for them |
| `storeAppliesEuRules($storeId = null)` | whether the store's company country is in the EU |

**The invoice** (`ConfigboxInvoiceDocument::asDocument()`) takes the order record's treatment
(`forOrder()`): a VAT-free invoice prints `->note` with `->buyerVatId` and `->sellerVatId`
(`invoice.taxNote`, `customerVatId`, `sellerVatId`). An order placed before 3.8.180 (no recorded
treatment) keeps the old note choice by the frozen country flags (`legacyExemptionKind()`).

**Commerce 2 line tax** - `Commerce2FreezeService::lineTax($position, $treatment)` decides each line's
rate and tax from the treatment, both ways: VAT-free → none; taxed under the EU rules → the rate of the
line's tax class for the delivery country (`getTaxRateForPlace()` without a VAT ID; Northern Ireland:
the class's default rate), applied to the line's net - also when the session that priced the cart paid
none. Where that rate is the one the cart used, the cart's amount is kept (same cents).
The place goes down to the city: `ConfigboxAddressPlace::find()` (`helpers/addressplace.php`) takes the county and city
chosen from the store's lists (kept in the address's `custom_fields`, copied onto the document's address snapshot as
`state_id`, `county_id`, `county_name`, `city_id`) as long as they fit the state; else it looks the typed city up among
the published cities of the state. A name that is there twice decides nothing: the state's rate applies. A store decides
otherwise in `onConfigboxFindAddressPlace`. A changed state or city takes the old county off the address
(`ConfigboxModelAddress::store()`). Until 4.0.2 only accounts without a saved address reached county and city. A rate
of 0 counts. Delivery and payment fees beside the lines are taxed for the same place (`feeFor()`).
`figuresForTreatment()` gives the totals and the tax per rate for a set of positions;
`treatmentForAddresses($cart, $billingId, $shippingId, $partyId)` the decision for chosen addresses.

## 4. Who asks it

| Channel | Where | How |
|---|---|---|
| Product, configurator, cart prices; storefront MCP / ACP / UCP price answers | `ConfigboxPrices::getTaxRate()` | `forCustomer()` on the session customer; exempt → 0, else the place rate. A store outside the EU keeps the old price rule (`legacyPriceIsVatFree()`) |
| The rate lookup by place | `ConfigboxPrices::getTaxRateForPlace()` | `forPlace()` |
| Cart (classic checkout) | `ConfigboxModelCart::getCartDetails()` | `$cart->taxTreatment`, `$cart->isVatFree` |
| Classic order, its fees, the order record / confirmation | `ConfigboxUserHelper::isVatFree()`, `getTaxRate()`, `ConfigboxModelOrderrecord` | with an order id: `forOrder()`; without: `forCustomer()`. `$orderRecord->taxTreatment` |
| Commerce 2 quote / order | `Commerce2FreezeService::freeze()` (`documentTreatment()`), `appendToQuote()` reuses the quote's; copied by `Commerce2ConvertService` | decided from the **document's own address snapshots** (delivery: shipping address; buyer country and VAT ID: billing address, else the customer party's `tax_id`), the cart's customer only when the document has no address - so a partner employee or staff member raising a quote for a German company gets the German company's treatment. Document `tax_treatment`; each line `tax_status` (`exempt`/`taxable`) and `taxability_reason`; an exempt EU treatment freezes the lines with no tax whoever's session priced the cart |
| Commerce 2 checkout summary | `ConfigboxViewCommerce2Checkout::prepareSummaryVars()`, XHR `commerce2checkout&task=summary` | priced for the addresses chosen in the form (`treatmentForAddresses()` + `figuresForTreatment()`, the freeze's decision), again on every address change; the note under the totals when VAT-free. `ConfigboxControllerCommerce2Checkout::getAddressChoice()` reads the addresses for the summary and for `placeOrder()` alike - a new address typed at checkout is priced as it stands (`treatmentForSnapshots()`) and stored when the order is placed |
| Commerce cart before checkout: cart page, exit screen, runtime / storefront MCP cart answer, agent checkout (ACP/UCP), PunchOut cart return | `Commerce2FreezeService::preview()` / `previewBasis()`; `ConfigboxViewCart` (`summary.php`), `ConfigboxViewCommerce2Exit` (the checkout's `summary` layout, re-asked on a select change - `commerce2exit.js`), `ConfigboxConfiguratorApiHelper::projectCart()` (`totals.taxBasis`, `totals.discount`), `ConfigboxAgentCommerce::view()`/`preview()`, `ConfigboxPunchoutHelper::freezeRequisition()` + `cxmlTax()` | the freeze's decision and figures before a document exists: for the addresses chosen, else the customer's **default** delivery / billing address (`defaultAddressIds()`: the party's defaults, else its first address), else the account (`documentTreatment()`'s fallback). Every place says which address the tax is for ("Tax for delivery to Springfield, United States, your default address. It is worked out again for the address you choose at checkout."). The figures include the customer-group discount split over the rates exactly as `ConfigboxDocumentDiscount::apply()` will (`ConfigboxDocumentDiscount::shares()`), so the checkout summary, the agent and the cart show what the order charges. Not with Commerce off, not where the host owns the checkout (Magento), not for a guest without a customer record - the session's prices stand there |
| Quote / order PDFs | `views/commerce2quotepdf` (`lines.php`) | the note and both VAT IDs under the totals |
| Invoice PDF | `ConfigboxInvoiceDocument::asDocument()`, `tmpl/invoice.php` | `forOrder()`: the note and both VAT IDs |
| Back office | order screen (customer block, **VAT** row), quote and sales order (under the totals) | `label` |

Net or gross display by customer group (`b2b_mode`) is untouched - it decides how a price is shown,
not whether VAT is due. Magento prices with the rate Magento computed (`cbtaxrate` in the session) on
its product pages; that rate is Magento's tax configuration and outside this helper.

### The rounding: one tax per line

The tax is calculated on a line's whole quantity and rounded once (`ConfigboxDiscountSplit::lineTax($net, $rate)`), in the
cart, the classic order and the Commerce documents alike. A cart or order discount is split over the
tax rates by net, and a rate's tax is the tax of its reduced net (`ConfigboxDiscountSplit::overLines()`).

A classic order stores net prices only and works its tax out on every load, so it says which rule it follows
(`cbcheckout_order_records.tax_rounding`, 3.8.358, class `ConfigboxOrderTaxRounding`):

| Value | Orders | Rule |
|---|---|---|
| `line` | every record made from 3.8.358 on | above |
| NULL | made before | the tax of one piece, per selection, rounded, times the quantity. Such a record keeps every amount. A checkout still open at the update becomes `line` as the customer goes on |
| `piece` | the checkout of a classic quotation sent before 3.8.358, while the cart still holds what was quoted | as NULL: the customer pays what the quotation says |

Copies (ordering again, "Copy to cart") are new records and follow the new rule.

## 5. Not covered

- **OSS / distance-selling threshold**: no switch, no threshold tracking. What exists: tax classes
  have per-country overrides, looked up by the delivery country - a store registered for OSS enters
  each destination country's rate there and `standard` customers pay it.
- **Services** (place of supply rules of Art. 44 / 45, reverse charge Art. 196) - a configurator sells
  goods; a store selling services needs other rules.
- **Proof of transport** for the Art. 138 exemption, triangulation, chain transactions, call-off stock.
- **Non-EU VAT systems** (UK, CH, NO for their own sellers) - a store outside the EU keeps the flags,
  and the shipped flags are not corrected for it (§1).

## 6. Tests

`tests/specs/backend/vat-treatment.spec.ts` (CHK-VAT-01..11 and, for a store outside the EU,
CHK-VAT-13..21, through the testautomation task `taxTreatmentScenario`); CHK-VAT-12 (the checkout summary follows the chosen address) in
`frontend/commerce2-tax-rates.spec.ts`; `frontend/commerce2-tax-by-address.spec.ts` (CTX-01..04, the cart,
exit screen and checkout before a document exists); `api/agent-commerce-tax-and-discount.spec.ts`
(AGC-TAX-01..05); the invoice's note in `backend/invoice-pdf.spec.ts` (INV-PDF-03).
