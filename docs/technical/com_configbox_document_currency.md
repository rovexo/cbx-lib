# com_configbox — document currency, preferred currency and document discounts

**Quotes, orders and payments name their currency by id and keep the frozen ISO code and rate; a
quote's currency is fixed once it is no draft; companies, parties and shop accounts have a preferred
currency; a document discount is split over its tax rates by net share.** Classes:
`ConfigboxDocumentCurrency` (`helpers/documentcurrency.php`), `ConfigboxDocumentDiscount`
(`helpers/documentdiscount.php`), `ConfigboxDiscountSplit` (`helpers/discountsplit.php`). Since 3.8.195.

Since CBX 4.2 `ConfigboxDocumentCurrency` forwards to the services in `src/Pricing/Currency/`
(`EnabledCurrencies`, `CurrencyChoices`, `CurrencyPreferences`, `AccountCurrencyPreference`,
`BaseCurrencyAmounts`, `DocumentCurrencyColumns`, `DocumentCurrencyRules`, `DocumentCurrencyConversion`);
the old names below keep working (`docs/internal/modernization/old-and-new-names.md` has each one).

## 1. Columns (update 3.8.195)

| Table | Column | Notes |
|---|---|---|
| `#__cbx_quote`, `#__cbx_order` | `currency_id INT UNSIGNED NULL` | FK `#__cbx_currencies(id)` (old name `#__configbox_currencies`) `ON DELETE RESTRICT`; NULL only for a legacy row whose code the store has no currency for |
| | `currency` `char(3)` | the ISO code, frozen (kept as it was) |
| | `currency_rate DECIMAL(10,5) NULL` | the currency's multiplier when the document was made; NULL for a legacy document in another currency than the base |
| `#__cbx_payment` | `currency_id` | FK, RESTRICT; set from the order, or from the code a provider reports |
| `#__cbx_company`, `#__cbx_party`, `#__cbx_users` (old name `#__configbox_users`) | `preferred_currency_id INT UNSIGNED NULL` | FK `ON DELETE SET NULL`; NULL = the store's default |
| `#__cbx_config` (old name `#__configbox_config`) | `customers_may_switch_currency` | `'1'` default |

Left on the ISO code, deliberately: `#__cbx_punchout_line` (a purchasing system's wire value),
`#__cbx_agent_checkout`, `#__cbx_agent_log` (old name `#__configbox_agent_log`) (logs of what was sent), `#__cbx_classic_payments` (old name `#__configbox_payments`) and
`#__cbx_classic_order_currencies` (old name `#__cbcheckout_order_currencies`) (the classic checkout's own frozen copy).

`ConfigboxDocumentCurrency::backfill()` maps `currency` → `currency_id` (and `currency_rate = 1` for the
base currency) on rows without an id; the update runs it, and the dashboard's setup checklist runs it on
each visit and lists what stays unmapped (`document-currencies`). Idempotent.

## 2. Making a document

The freeze writes lines in the **base currency** (as the cart prices them -
`Commerce2FreezeService::positionNet()` is the one place a line's net is read from a position; a host
price, e.g. Magento's, is already in the position via `ConfigboxPrices::withHostProductPrice()`). Then
`forNewDocument()` picks the currency:

1. the one asked for (`currencyId` in the freeze spec: id or ISO, enabled currencies only);
2. for a document raised for somebody else: that customer's preferred currency (party, then company,
   then account);
3. the storefront's current currency where there is a choice (switcher or signed-in preference);
4. the author's preferred currency (API, agents);
5. a guest or the CLI: the base currency; otherwise the storefront's current currency
   (`ConfigboxCurrencyHelper::getCurrency()`, the default currency when there is no choice), else the base.

`setForNewDocument()` writes `currency`, `currency_id`, `currency_rate` and scales every money column of
the lines, configs, tax rows and the document once by the rate (tax recomputed from net x rate). The
cart's group discount is multiplied by the same rate and applied after (§4). Punchout passes the base
currency explicitly.

## 3. Changing it

`getQuoteFrozenReason($row)` is '' while `status = 'draft'`, no company approval is pending, no store
approval is pending and the quote is not converted; orders always have a reason. `guardStore()` runs in
the quote and order models' `store()` (back-office form, REST PATCH `currencyId` / `currency`): a change
on a frozen document throws `KenedoValidationException` (422); otherwise the plain write keeps the stored
values and `changeQuoteCurrency()` scales everything by newRate / oldRate, re-applies the discount and
the partner's commission. Never a relabel.

Approval limits are base-currency amounts: `toBase()` / `sqlToBase()` divide by `currency_rate`.

## 4. Document discount split

`D_r = D x net_r / net_total`, each rounded to the minor unit (2 decimals), the remainder on the largest
share; `tax_r = (net_r - D_r) x rate_r` (`ConfigboxDiscountSplit::byRate()`). Stored as one
document-level row per rate in `*_tax_rate` (`line_id IS NULL`, negative taxable and tax) by
`ConfigboxDocumentDiscount::apply()`; `total_discount` is positive, `total_net` is after the discount. The
classic cart splits the same way by rate, then by position. Previews of what an order will charge (checkout
summary, Commerce cart, agent checkout) use the same arithmetic without a document,
`ConfigboxDocumentDiscount::shares()`.

Since 3.8.205 `D` = `cart_discount` (the cart's customer-group discount, a fixed amount) + `discount_pct` % of
the lines' net (`amountFor()`), worked out again by `reapply()` after every price change - see
[Quote line prices](com_configbox_quote_line_prices.md#the-quote-discount). A group discount counts as a
discount whatever sign it was entered with: `ConfigboxCustomerGroupHelper::getDiscount()` /
`getDiscountRecurring()` take `-abs(value)` (`reduction()`), where until 2026-12-13 a positive entry raised
the price and its tier never won (DISC-06; breaking-changes log).

## 5. Preferred currency at runtime

`ConfigboxCurrencyHelper::determineCurrentCurrency()`: the switcher's choice (request, then session) when
`customers_may_switch_currency` is on; else / otherwise the signed-in account's preferred currency
(`getPreferredForCbUser`: company first, then the account); else the default currency. Sign-in
(`onLoginUser`, `completeSignIn`) calls `applyPreferredCurrency()`, which sets the session currency. A
preferred currency that is disabled counts as none (checklist item `preferred-currencies`).

## 6. API

- quote / order: `currency`, `currencyId`, `currencyRate`, `discountByRate`; writable `currencyId` or
  `currency` on a quote (422 when frozen), on an order always 422.
- company / party: `preferredCurrencyId`, `preferredCurrency` (ISO); writable by id or ISO code; an
  unknown or disabled currency is 422.
- `/v1/my`: `preferredCurrency` {id, code} or null.

Tests: `tests/specs/frontend/commerce2-document-currency.spec.ts` (CUR-01..09),
`commerce2-discount-per-rate.spec.ts` (DISC-01..06).
