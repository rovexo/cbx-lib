# com_configbox — tax treatment: who pays VAT, where, and at which rates (ConfigboxTaxTreatment)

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
`#__cbx_states.iso_code` (old name `#__configbox_states`) within the country, written `US-CA` or `CA`
(`Commerce2FreezeService::stateIdForSubdivision()`, carried as `deliveryStateId` on the treatment
`documentTreatment()` builds). Under the EU rules the class's state rate replaces the country's; in a
store outside the EU the place rate replaces the cart's own tax. A state the store does not know changes
nothing.

**Where the code is (since the move to services, December 2026).** `ConfigboxTaxTreatment` and `ConfigboxOss`
keep every static method and constant and forward to services under `Rovexo\CbxCore\Pricing\Tax\`. New code
asks for the service (`Cbx::get(TaxTreatments::class)` or a constructor parameter):

| Old | New |
|---|---|
| `forCustomer`, `forPlace`, `storeAppliesEuRules`, `kindLabels` | `TaxTreatments::` the same names |
| `legacyIsVatFree` | `TaxTreatments::isVatFreeByOldOrderRule` |
| `forOrder`, `recordForOrder` | `DocumentTaxTreatments::forClassicOrder`, `recordForClassicOrder` |
| `forQuote`, `forSalesOrder`, `getDocumentColumns`, `writeDocumentColumns`, `getCustomerVatId` | `DocumentTaxTreatments::` the same names |
| `isEuCountry`, `EU_COUNTRIES` | `TaxTreatmentRules::isEuCountry`, `::EU_COUNTRIES`, and `::decide` for the rules themselves |
| `normalizeVatId`, `isWellFormedVatId`, `vatPrefixForCountry`, `VAT_ID_PATTERNS` | `VatIdFormat::normalize`, `::isWellFormed`, `::prefixForCountry`, `::PATTERNS` |
| the kind constants, the returned record | `TaxTreatment::DOMESTIC` ..., value object `TaxTreatment` (`->record` is the old record) |
| `ConfigboxOss::getMode`, `taxationCountry`, `isDistanceSale`, `chargesDestination`, `grossKeepFactor` | `OneStopShop::getMode`, `getTaxationCountry`, `isDistanceSale`, `chargesDestination`, `getGrossKeepFactor` |
| `ConfigboxOss::thresholdStatus`, `getThreshold`, `countYear` | `DistanceSalesThreshold::getStatus`, `getAmount`, `countYear` |
| `ConfigboxOss::inEur`, `eurPerUnit`, `formatEuro` | `Pricing\Currency\EuroAmounts::inEur`, `eurPerUnit`, `format` |

The events (`onConfigboxDecideTaxTreatment`, `onConfigboxOssThresholdStatus` ...) and the texts keep their names.

## 1. The rules (seller in an EU member state, supplies of goods)

The seller's country is the store's company country (**Store Information**, `cbx_shopdata.country_id` (old name `configbox_shopdata`)).
The country that decides is the **delivery** country (the billing country when there is none).

| Kind | When | VAT | Legal basis |
|---|---|---|---|
| `domestic` | delivered in the seller's country - VAT ID or not | charged | place of supply where the goods are (Art. 32 Directive 2006/112/EC); no exemption applies inside one member state |
| `intra_eu_exempt` | delivered to another member state, buyer has a well-formed VAT ID whose prefix is the buyer's (billing) country, and that is not the seller's | not charged; note + both VAT IDs on the documents | Art. 138(1) Directive 2006/112/EC (exempt intra-Community supply); Art. 226(4) and (11) - invoice shows the buyer's VAT ID and the reference to the exemption |
| `export_exempt` | delivered outside the EU (CH, NO, GB except Northern Ireland, US ...), VAT ID or not | not charged; export note | Art. 146(1)(a) Directive 2006/112/EC |
| `standard` | delivered to another member state, no usable VAT ID (a consumer, a malformed ID, an ID of another country) | charged | Art. 32 / 33 Directive 2006/112/EC; for distance sales above the EUR 10,000 EU-wide threshold the destination rate (Art. 33(a), Art. 59c) - see §5 |
| `exempt` | store outside the EU (or without a company country), or a classic order from before 3.8.180, exempt by the country flags | not charged | the store's own country settings |

**A store outside the EU** reads the countries' flags (`isVatFreeByFlags()`), with one rule on top: a
VAT ID exempts nobody whose goods are delivered in the store's own country. The price rule and
the order rule both say so: a Swiss company with a VAT number pays a Swiss store's prices with tax, in the
shop, on the classic order and on a Commerce quote with its fees. A home country flagged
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

Since 3.8.385 the exemption depends on what VIES says. One service, `ConfigboxVatIdValidation`
(`helpers/vatidvalidation.php`), asks it through a provider (`vatid/`); the shipped one is VIES over its
REST API (`POST https://ec.europa.eu/taxation_customs/vies/rest-api/check-vat-number`, https, 3 s to
connect, 8 s in all). SOAP is gone, and so is the dashboard warning about the php-soap extension.

**Qualified check.** The request carries the store's own VAT ID (`shopuid`, when it is a well-formed EU
one) as `requesterMemberStateCode` / `requesterNumber`, so a valid answer comes with a
`requestIdentifier` - the **consultation number**, the seller's proof of due diligence. Without a store
VAT ID, or when VIES rejects it (`INVALID_REQUESTER_INFO`), the check is asked again without it.

**One normaliser.** `normalize()` is `ConfigboxTaxTreatment::normalizeVatId()`; `completeWithCountry()`
adds the EU prefix of the country to a bare number (GR → `EL`). `XI` (Northern Ireland) is checked
like a member state.

**Statuses:** `valid`, `invalid` (VIES says no), `unavailable` (VIES or the member state did not
answer: `MS_UNAVAILABLE`, `TIMEOUT`, `SERVICE_UNAVAILABLE`, `MS_MAX_CONCURRENT_REQ`, HTTP / network
errors), `bad_input` (malformed - not sent at all when the pattern already fails; `INVALID_INPUT`,
`VOW-ERR-*`), `unsupported` (no provider for the prefix: CH, GB ...), `unchecked`.

**Stored.** Every answer is a row of `#__cbx_vat_id_check` (normalized VAT ID, provider, status, error
code, consultation number, requester VAT ID, trader name and address, context, `checked_at`). The
latest row is reused: a valid one for `vat_id_check_days` days (setting, 30), an unavailable one for 15
minutes, any other for a day. The Commerce address keeps a pointer (`tax_id_validation_check_id`) and
copies status, date and reference into `tax_id_validation_*`.

**On documents.** `#__cbx_quote`, `#__cbx_order` and `#__cbx_classic_order_records` (old name `#__cbcheckout_order_records`) carry
`vat_id_check_id`, `vat_id_check_status`, `vat_id_check_ref`, `vat_id_checked_at` and
`vat_id_not_verified`. The freeze (`Commerce2FreezeService::freeze()`, through
`prepareForDocument()` before its transaction) and `recordForOrder()` write them; `Commerce2ConvertService`
copies them from the quote to the order. The address snapshots carry the address's status too.

**The decision.** `decide()` stays pure: it takes `$vatIdAccepted`. `forCustomer()` / `forPlace()`
first decide as if the ID were accepted; only when that gives `intra_eu_exempt` is VIES asked
(`forExemption()`), so the domestic, export and consumer paths never call it. `accepted` is true for
`valid`, and for `unavailable` / `unchecked` under the policy `accept`.

| VIES says | Setting `vat_id_unverified_policy` | Treatment | Document |
|---|---|---|---|
| valid | - | `intra_eu_exempt` | consultation number + date printed |
| invalid / bad_input | - | `standard` (VAT) | customer told why (`getCustomerMessage()`) |
| unavailable | `charge` (default) | `standard` (VAT) | `vat_id_not_verified = 1`, re-checked later |
| unavailable | `accept` | `intra_eu_exempt` | `vat_id_not_verified = 1`, re-checked later |

**Never silently open.** A not-verified document is listed on the Dashboard (`vat-id-unverified`,
last 30 days), VIES not answering three checks in a row raises `vat-id-service`, and the scheduled job
`vat_id_recheck` (`configbox:vatids:recheck`, hourly; falls back to the routine cleanup) asks again
for the documents of the last 60 days. A later answer updates the document's check columns, never its
tax.

**Endpoint.** Env `CBX_VIES_ENDPOINT`, else system var `vies_endpoint`: `live` = production; `self` or
empty on a development host (`ConfigboxLicense::isDevelopmentHost()`) = the mock
`build/vies-mock/server.php`; a URL = that URL (https, or http on a development host). Production hosts
always ask the real VIES unless a URL is set.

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
| Quote / order PDFs | `views/commerce2quotepdf` (`lines.php`) | the note and both VAT IDs under the totals; for a valid VIES check the line `.cb-vat-id-check-line` (consultation number and date, `vatIdProofLine()`) |
| Invoice PDF | `ConfigboxInvoiceDocument::asDocument()`, `tmpl/invoice.php` | `forOrder()`: the note, both VAT IDs and the `.cb-vat-id-check-line` (`invoice.vatIdCheck`) |
| Back office | `ConfigboxViewAdminvatidcheck` in the parts `vatidcheck` of `salesorder`, `quote`, `adminorder`, `address`, `admincustomer` | status, consultation number, date, "not verified", a name hint; **Check the VAT ID again** (`adminvatidcheck/recheck`) |
| Order summary | `views/cart/tmpl/summary_vatid.php` | the customer message when VIES did not confirm the ID |
| Back office | order screen (customer block, **VAT** row), quote and sales order (under the totals) | `label` |

Net or gross display by customer group (`b2b_mode`) is untouched - it decides how a price is shown,
not whether VAT is due. Magento prices with the rate Magento computed (`cbtaxrate` in the session) on
its product pages; that rate is Magento's tax configuration and outside this helper.

### The rounding: one tax per line

The tax is calculated on a line's whole quantity and rounded once (`ConfigboxDiscountSplit::lineTax($net, $rate)`), in the
cart, the classic order and the Commerce documents alike. A cart or order discount is split over the
tax rates by net, and a rate's tax is the tax of its reduced net (`ConfigboxDiscountSplit::overLines()`).

**A rate of two taxes** (GST + PST, GST + QST - `ConfigboxTaxRates`, 3.8.404) is still one rate per line, but its tax is
each tax on its own base, rounded to the cent half up on its own, added up (`ConfigboxTaxRates::taxOn($net, $rate,
$components, $decimals)`, the amounts from `parts()`; December 2026). That is Canadian practice: GST/HST under the
Excise Tax Act (rounding s. 165.2(2): under half a cent drops, half a cent and more is a cent; per item or per invoice
total both allowed - CBX does it per line, as for VAT), PST and QST under the provinces' own acts, QST on the price
without GST since 1 January 2013 (Revenu Québec, "Calculating the Taxes"). Of 824.49: GST 41.22 + PST 57.71 = 98.93,
where 12 % in one go is 98.94. It applies wherever a line's tax is worked out: the cart (`ConfigboxPrices::getLineTax()`,
which reads the customer's taxes with `ConfigboxPrices::getTaxes()`), the checkout figures and the freeze
(`Commerce2FreezeService::lineTax()`, `figuresIn()`, the retax of frozen lines), a line's own price
(`LinePriceLayers::taxOf()`) and a document's currency (`DocumentCurrencyConversion::retaxSeparately()`). Where a
document shows the taxes (`ConfigboxTaxRates::split()` / `expand()`), each tax is the sum of the lines' own amounts of
it (`componentsByRateOf()` gives them as `lineAmount`); where those do not add up to the rate's tax - a document
discount, lines frozen before the change at the combined rounding - each tax but the last is worked out on its own of
the taxable amount and the last takes what remains, so the taxes always add up to the document's tax. A rate of one
tax, or components that are not the rate (Magento's own rate), is rate x net as before.

Not yet: a document-wide or customer-group discount takes the tax off at the combined rate (`ConfigboxDocumentDiscount::shares()`,
`ConfigboxDiscountSplit::overLines()`, by the rate rounded to two decimals) - the order's tax can be a cent off the separate
rounding there. The classic checkout knows no second tax.

A classic order stores net prices only and works its tax out on every load, so it says which rule it follows
(`cbx_classic_order_records.tax_rounding`, 3.8.358, class `ConfigboxOrderTaxRounding`):

| Value | Orders | Rule |
|---|---|---|
| `line` | every record made from 3.8.358 on | above |
| NULL | made before | the tax of one piece, per selection, rounded, times the quantity. Such a record keeps every amount. A checkout still open at the update becomes `line` as the customer goes on |
| `piece` | the checkout of a classic quotation sent before 3.8.358, while the cart still holds what was quoted | as NULL: the customer pays what the quotation says |

Copies (ordering again, "Copy to cart") are new records and follow the new rule.

## 5. Not covered

- **OSS for services** and the import scheme (IOSS): only the Union scheme for goods is covered (§7).
- **Services** (place of supply rules of Art. 44 / 45, reverse charge Art. 196) - a configurator sells
  goods; a store selling services needs other rules.
- **Proof of transport** for the Art. 138 exemption, triangulation, chain transactions, call-off stock.
- **Non-EU VAT systems** (UK, CH, NO for their own sellers) - a store outside the EU keeps the flags,
  and the shipped flags are not corrected for it (§1).

## 7. Place of taxation, EU rates, a second tax, exemptions (3.8.404 - 3.8.407)

### Where a consumer sale is taxed (`ConfigboxOss`, `helpers/oss.php`)

For a `standard` treatment (an EU consumer, or a business whose VAT ID does not exempt it) delivered to
**another** member state, `ConfigboxTaxTreatment` sets `taxationCountryCode`:

| Setting `oss_mode` | Taxed in |
|---|---|
| `off` (default) | the delivery country - the pre-3.8.404 behaviour: its country override, else the class default |
| `threshold` | the store's country while `ConfigboxOss::thresholdStatus()->exceeded` is false; the delivery country after |
| `registered` | the delivery country |

`oss` on the treatment is true when the sale is taxed in the delivery country under `threshold` /
`registered`. The threshold status sums net amounts of placed orders taxed `standard` with a delivery
country in the EU other than the store's (Commerce `#__cbx_order` with `total_net * eur_rate`, classic
`#__cbx_classic_order_records` positions) for the current and the previous calendar year, cached one hour
in system var `oss_threshold_status` and dropped after every standard order (`ConfigboxOss::forget()`).
`share >= 0.8` sets `warn` (dashboard issue `oss-threshold-near`), `exceeded` `oss-threshold-exceeded`.

Every quote and order records `taxation_country`, `delivery_country`, `oss_scheme` and `eur_rate` (euros per unit of
the document currency at freezing); lines and tax-rate rows carry `taxation_country`. Documents frozen
before 3.8.406 have NULL and are read with the delivery country (`applyRecorded()`), so a retax of an old
quote does not move it.

**Gross prices kept** (`oss_keep_gross`, default off): `ConfigboxOss::grossKeepFactor()` multiplies a
consumer's net price by `(1 + home rate) / (1 + destination rate)` in `Pricing\NetGrossConversion::fromEntered()`
(`src/Pricing/NetGrossConversion.php`; every price of `ConfigboxPrices` goes through it), only
when `oss` is true. The factor is applied to the price, not to the tax, so documents stay consistent. Not
applied on Magento 2 (Magento's own price display rules).

### The EU rate table (`ConfigboxEuVatRates`, `#__cbx_eu_vat_rate`)

Rows `country_code, category, rate, valid_from, note, source, is_seed`; categories `standard`, `reduced`,
`reduced_low`, `super_reduced`, `zero`, `parking`. Seeded from `helpers/data/eu_vat_rates.php` (source and
the uncertain entries are named in its header); a seed run replaces only rows with `is_seed = 1`, so a rate
edited in the admin survives. A tax class opts in with `eu_rate_category` (NULL = unused). Resolution in
`ConfigboxTaxRates::resolve()`: city > county > state > country override > the table's newest row with
`valid_from <=` the date > class default. A category missing for a country falls back to its standard rate.
Classic orders freeze the table rows they used as country rows (`freezeEuTableRates()`).

### A second tax (`ConfigboxTaxRates`, `helpers/taxrates.php`)

Every rate record - the class (`#__cbx_tax_classes` (old name `#__configbox_tax_classes`)), its place rows (`#__cbx_tax_class_rates` (old name `#__configbox_tax_class_rates`)) and
the frozen copies of classic orders - has `tax_name`, `tax2_name`, `tax2_rate`, `tax2_compound`. **The engine
keeps charging one combined rate**: `combine()` gives `r1 + r2` or, compounded, `r1 + r2 * (1 + r1/100)`
(e.g. 5 + 9.975 * 1.05 = 15.47375; note that Quebec's QST is NOT compounded since 2013 - Revenu Québec charges it on the price without GST, so a Quebec rate is 5 + 9.975 = 14.975 with compounding off). Splitting is presentation: a line keeps its components as
`tax_components` JSON (NULL for a single unnamed tax, so nothing changes for existing stores), and
`ConfigboxTaxRates::expand()` turns a combined tax row into one row per component - taxable of the second
tax is net (or net + first tax when compounded), amounts split so they add up to the combined row exactly.
The API's `taxes[]` carries `kind` (`primary` / `secondary` / `single`) and `expanded`; the document's
`taxPlace` block names taxation country, delivery country, OSS and the exemption.

### Tax-exempt customers (`ConfigboxTaxExemption`, `#__cbx_tax_exemption`)

An exemption belongs to a customer **or** a customer group (the customer's own first), with certificate
number, type (`getTypeChoices()`, open via event), reason, issuing region, scope (`all` / `secondary`), country and
state codes, `valid_from` / `expires_on`. `findFor()` picks the first valid one covering the delivery place.
Scope `all` makes the treatment `customer_exempt` (no tax, note with the certificate); `secondary` keeps the
treatment and drops the second component (the rate is resolved with `skip = secondary`). Documents record
`tax_exemption_id` and `tax_exemption_ref`. The dashboard lists certificates expiring within 30 days.

### VAT reports (`ConfigboxTaxReport`, `helpers/taxreport.php`)

- `ossReport($year, $quarter)`: rows per taxation country and rate of orders with `oss_scheme = 1` placed in the
  quarter, plus corrections for orders reversed (`tax_reversed_at`) in the quarter but placed earlier
  (negative, labelled with their own quarter). Non-EUR documents are converted with the ECB rate of the
  quarter's last day (`ConfigboxEcbRates`, `#__cbx_exchange_rate`: fetched from the ECB's daily / 90-day XML,
  or entered by hand; `missingRates` lists a currency without any rate). Until that rate is published (a quarter
  that has not ended, or the day before the ECB's 16:00 publication) a currency is converted at the latest stored
  rate and the return is **provisional** (`provisional`, `provisionalRates`, per row `provisional`): the screen
  marks it and warns not to file, every export needs a confirmation and is named `…-provisional`, the CSV carries a
  warning row. Nothing is stored - each read converts again, so the return turns final by itself once the rate is
  there (Martin, 21 Dec 2026: "provisional, then final").
- `ecSalesList($year, $period)`: `intra_eu_exempt` orders summed per customer VAT ID (month `1..12` or `Q1..Q4`).
- Reversal: `markReversed($docType, $id)` sets `tax_reversed_at` once - called when a Commerce order is
  cancelled and when a classic order reaches a status of `reversalStatuses()` (cancelled, refunded). A
  "refunded" status of a later package calls the same method.

## 6. Tests

`tests/specs/backend/tax-oss-second-tax.spec.ts` (TAX-C-01..09, through `taxFixture`, `taxDocumentScenario`,
`taxReport`, `taxConsumerPrice`): OSS registered and threshold, the OSS return with a USD order and a correction,
the EC Sales List, kept gross prices, GST + PST, HST, QST at 9.975 % on net and a compounded second tax, exemptions, a template override.

The VIES check: `tests/specs/backend/vat-id-check.spec.ts` (VIES-01..), against the mock.
`tests/specs/backend/vat-treatment.spec.ts` (CHK-VAT-01..11 and, for a store outside the EU,
CHK-VAT-13..21, through the testautomation task `taxTreatmentScenario`); CHK-VAT-12 (the checkout summary follows the chosen address) in
`frontend/commerce2-tax-rates.spec.ts`; `frontend/commerce2-tax-by-address.spec.ts` (CTX-01..04, the cart,
exit screen and checkout before a document exists); `api/agent-commerce-tax-and-discount.spec.ts`
(AGC-TAX-01..05); the invoice's note in `backend/invoice-pdf.spec.ts` (INV-PDF-03).
