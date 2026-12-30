---
description: "Change how CBX asks 'I'm buying as: a private person / a company': decide the buyer type yourself with an event, override the block and the back-office panel, add a field, hook into the page script."
---

# "I'm buying as": the buyer type

> **Scope:** `ConfigboxBuyerType` (`helpers/buyertype.php`) and what hangs off it ·
> **Audience:** developers customizing a store · **See also:**
> [The legal layer](com_configbox_legal_checkout.md), [VAT ID check](com_configbox_vat_id_check.md),
> [Taxes](com_configbox_taxes.md)

At the start of the Commerce checkout's address step and in the quote request the buyer says whether
they buy as **a private person** or **a company** (with the company's name and, optionally, its VAT
ID). The answer is kept on the customer (`#__cbx_party.buyer_type`, `buyer_company_name`,
`buyer_type_source`, `buyer_type_changed_at`; the VAT ID is the party's `tax_id`) and frozen into
every order and quote (`#__cbx_order.buyer_type` / `buyer_type_source` / `buyer_type_note`,
`#__cbx_quote.buyer_type` / `buyer_type_source`). It decides:

- **who is a consumer**: `ConfigboxWithdrawal::isConsumerOrder()` reads the order's `buyer_type`
  (`private` = consumer): the withdrawal link and wording, the made-to-spec notice and the order mail
  follow it - so does every order mail's footer, which links the withdrawal policy for a consumer's order
  only (`ConfigboxMailHelper::frame($html, $legalLinkKeys)`, the frame's `$this->legalLinkKeys` in
  `emailtemplate/default`). Orders without a recorded answer (made before the feature) keep the old guess (VAT ID,
  company in the billing address, intra-EU exempt, PunchOut, company account, sales partner); the
  back office labels them "Not recorded · guessed". No migration writes guesses.
- **net or gross prices**: `ConfigboxPrices::groupShowsNet($b2bMode, $buyerType)` answers false for a
  private person, so a customer in a net-price group who buys as a private person sees prices with
  VAT. The checkout's summary says so in a reserved line under the total. The order's and the quote's
  PDFs and the Commerce invoice follow the recorded type the same way (`ConfigboxViewCommerce2Quotepdf::
  getDocumentBuyerType()`): a private person's documents include the VAT; otherwise the group decides.
- **the addresses' company and VAT ID**: a company's name and VAT ID go onto the billing address and
  its snapshot; a private person's snapshots carry no VAT ID.

Company accounts, sales partners' people and PunchOut buyers always buy as a company and are not
asked. A store that sells to one side only (`ConfigboxBuyerType::whoBuys()`: `both` |
`consumers` | `businesses`, the setting "Who buys from you?", `buyer_types`, read with
`ConfigboxComplianceRules::getBuyerTypes()`) shows no choice. A quote's buyer type is carried into its order; there is no switch
at acceptance. Staff can correct an order's value with a required reason; it is written to the staff
activity, the order's prices stay and nothing is sent.

## Events

| Event | Arguments | Style | When |
|---|---|---|---|
| `onConfigboxBuyerTypeResolve` | `(&$resolved, $partyId, $context)` | A | Every time the buyer type is worked out - the checkout, the quote request, the customer area, the prices. `$resolved`: `type` (`private` \| `company` \| `''`), `source`, `fixed` (bool: no choice is shown), `companyName`, `vatId`, `stored` (what is kept on the customer). `$context`: `checkout`, `quote_request`, `account`, `display`. Set `type` and `fixed = true` to decide it yourself (a customer group that is always business, a B2B-only domain); the block then shows no choice. |
| `onConfigboxBuyerTypeBeforeStore` | `(&$values, $partyId)` | A | Before the answer is kept on the customer. `$values`: the `#__cbx_party` columns about to be written (`buyer_type`, `buyer_company_name`, `buyer_type_source`, `buyer_type_changed_at`, `tax_id` - `false` leaves a column alone). Throw a `KenedoValidationException` to refuse with its message. |
| `onConfigboxBuyerTypeAfterStore` | `($values, $partyId)` | R | After it is kept. |
| `onConfigboxBuyerTypeCorrected` | `($orderId, $from, $to, $reason)` | R | Staff corrected an order's buyer type in the back office (after the staff activity entry). |
| `onConfigboxWithdrawalIsConsumer` | `(&$isConsumer, $order)` | A | Unchanged: the last word on who is a consumer, after the buyer type or the guess. |

Example - everybody in customer group 7 buys as a company, without being asked:

```php
<?php
defined('CB_VALID_ENTRY') or die();

class ObserverBuyerTypeByGroup {

	function onConfigboxBuyerTypeResolve(&$resolved, $partyId, $context) {
		if ((int) ConfigboxUserHelper::getGroupId() === 7) {
			$resolved->type = ConfigboxBuyerType::TYPE_COMPANY;
			$resolved->source = 'store';
			$resolved->fixed = true;
		}
	}
}
```

saved as `<customization>/custom_observers/BuyerTypeByGroup.php` and registered with a published connector
record (the **Connectors** screen; see [Events and observers](com_configbox_events_and_observers.md), section 4).

## Templates

The block is one embedded view, **`commerce2buyertype`**, shown by the checkout, the quote request and
the customer area's Overview - override it once and all three change. Its parts:

| Part | What |
|---|---|
| `default` | The block: a fixed type's line (`.cb-buyer-type-fixed-title`, in the customer area with a quiet `.cb-buyer-type-fixed-note`), a returning customer's choice with "Change", the options, the company fields. |
| `known` | A returning customer's choice in one line (checkout) or as a list (customer area), with "Change" / "Choose now". |
| `choice` | The two options (`input[name="buyer_type"]`, required). |
| `company` | Company name (`buyer_company_name`, required) and VAT ID (`buyer_vat_id`, optional), with the VAT notice. |
| `vatnotice` | What VIES said: confirmed (with the reverse-charge line), not confirmed, not answering, or "without a VAT ID we charge VAT". |
| `actions` | The customer area's "Save" and "Cancel". |

Each page has its own part that embeds it, to change one place only: `commerce2checkout/buyertype`,
`commerce2exit/buyertype`, `commerce2customer/buyertype_card`, and `commerce2partner/quotedialog_buyertype` for the
configurator's "Add to a quote" window (a new quote of the buyer's own; not shown where a sales partner quotes for a
customer). Where the host owns the checkout (Magento), the customer area's "Not chosen yet" says the answer is asked
at the next quote request (`BUYER_TYPE_NOT_CHOSEN_TEXT_QUOTE`) instead of the next checkout. The checkout's summary line about
prices is `commerce2checkout/pricenote`. Copy a part to
`<customization>/templates/<view>/<part>.php`.

In the back office the order's and the quote's panel is the view **`adminbuyertype`** (parts `default`
and `correct`), embedded by the parts `salesorder/buyertype` and `quote/buyertype`, which put it in a box
of the page (`cb-doc-box`, `.cb-order-buyer-type` / `.cb-quote-buyer-type`).

## Fields

`buyer_type`, `buyer_company_name`, `buyer_type_source` and `buyer_type_changed_at` are properties of
`ConfigboxModelParty` (the Commerce customer form, the API, exports): change their label or add a field
of your own beside them with `model_property_customization/party.php`. On the customer form "Buys as"
is a `radio` property with `'stacked' => true` (Bootstrap radios one under the other) and
`'choiceHints'` (value => a quiet line under that choice); any radio property can use both. The lines
under it (what the answer decides, who chose it last and when) are the `buyertypeinfo` property
`buyer_type_info` - its template is `external/kenedo/properties/tmpl/buyertypeinfo.php`, overridable as
any property template. The order's and the quote's
`buyer_type` / `buyer_type_source` (and the order's `buyer_type_note`) are read-only properties of
`ConfigboxModelSalesOrder` / `ConfigboxModelQuote`.

## Page script

The module `configbox/buyertype` handles the block wherever it is, on a full page load and after an XHR
injection (its handlers are delegated from the document and bound as soon as the module loads, also where a host
loads scripts late or asynchronously):

| Hook | What |
|---|---|
| `[data-cb-buyer-type]` | The block. `data-context` (`checkout`, `quote_request`, `account`), `data-fixed="1"` for a fixed type, `data-chosen`, `data-cb-ready="1"` once the handlers are bound (until then "Change" and "Cancel" take no clicks; a block put in by XHR gets it from `initBlocks(scope)`). |
| `[data-cb-buyer-company]` | The company fields (hidden unless "a company"). |
| `[data-cb-buyer-vat]` / `[data-cb-buyer-vat-notice]` | The VAT ID field and its notice's place (`aria-live`). |
| `[data-cb-buyer-known]`, `[data-cb-buyer-change]`, `[data-cb-buyer-cancel]` | A returning customer's line, "Change", "Cancel". |
| `[data-cb-price-note]` | The checkout summary's reserved line under the total. |

Event **`cbBuyerTypeChanged`** bubbles from the block when the choice changes (`detail.buyerType`) and
when the VAT ID field is left (`detail.vatId` as well). The checkout and the quote request ask for their
figures again on it:

```js
document.addEventListener('cbBuyerTypeChanged', (event) => {
	console.log('Now buying as', event.detail.buyerType);
});
```

In the back office `configbox/adminbuyertype` fires **`cbBuyerTypeCorrected`** (`detail.buyerType`)
from the fresh panel after a correction.

## Texts

Every text has a `BUYER_TYPE_*` key; change it in `overrides.ini` (see
[Language overrides](com_configbox_language_overrides.md)) - for example

```ini
BUYER_TYPE_OPTION_COMPANY="A business"
BUYER_TYPE_OPTION_COMPANY_HINT="For your company or trade."
```
