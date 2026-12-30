---
description: "Change how CBX checks VAT IDs: add a provider of your own beside VIES, step into every check with an event, and override the back-office panel and the customer notice."
---

# The VAT ID check: providers, events and templates

> **Scope:** `ConfigboxVatIdValidation` (`helpers/vatidvalidation.php`) and what hangs off it ·
> **Audience:** developers customizing a store · **See also:**
> [Tax treatment](../technical/com_configbox_tax_treatment.md#2-vies),
> [Set up taxes](../admin-guide/commerce/set-up-taxes.md#who-pays-vat)

Since CBX 4.2 `ConfigboxVatIdValidation` forwards to service classes (`Pricing\Tax\VatIdChecks`,
`VatIdProviders`, `DocumentVatIdChecks` and others): every call below works as before, and a store can
replace one of the services ([Service classes](com_configbox_service_classes.md)). Providers are written
and found as before.

CBX asks the EU's VIES service whether a customer's VAT ID is valid before a delivery to another EU
country goes out VAT-free. Everything about that check can be changed from the customization folder
(`data/customization/` on Joomla) - no core file is edited.

## Providers

A provider answers for VAT ID prefixes. CBX ships one, `vies` (`vatid/providers/vies/provider.php`),
for the 27 member states (`EL` for Greece) and `XI` (Northern Ireland). Add one of your own - for a
national service, a commercial lookup, or a Swiss UID check - as

```
<customization>/vat_id_providers/<key>/provider.php
```

with a class `ConfigboxVatIdProvider<Key>` extending `ConfigboxVatIdProvider`:

```php
<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxVatIdProviderChuid extends ConfigboxVatIdProvider {

	public function getKey() { return 'chuid'; }

	public function getTitle() { return KText::_('VAT_ID_PROVIDER_CHUID', 'Swiss UID register'); }

	public function supportsPrefix($prefix) { return $prefix === 'CH'; }

	public function check($prefix, $number, $requesterPrefix, $requesterNumber) {
		$answer = $this->newAnswer();
		// ... ask the service ...
		$answer->status = ConfigboxVatIdValidation::STATUS_VALID;   // valid, invalid, unavailable, bad_input
		$answer->requestIdentifier = '';                             // the service's reference, if any
		$answer->name = '';                                          // the registered name, if disclosed
		$answer->address = '';
		return $answer;
	}
}
```

Providers in the customization folder are asked **first**, so one that supports a VIES prefix takes
it over. A provider throws nothing it can avoid: a network failure is `unavailable`, which the store's
setting *When VIES cannot be reached* handles. Answers are stored and reused like VIES's.

## Events

| Event | Arguments | Style | When |
|---|---|---|---|
| `onConfigboxBeforeVatIdCheck` | `(&$request)` | A | Before a provider is asked. `$request`: `vatId`, `prefix`, `number`, `context` (`tax`, `customer`, `address`, `admin`, `recheck`), `force`, `result` (null). Set `result` to an object from `ConfigboxVatIdValidation::newResult()` to answer yourself - no provider is asked, the result is stored like any other. |
| `onConfigboxAfterVatIdCheck` | `(&$result)` | A | After a provider answered, before the result is stored. Change the status, add a note to `traderName`, or record the answer elsewhere. |
| `onConfigboxVatIdDocumentRechecked` | `($docType, $docId, $check)` | R | A quote (`quote`), Commerce order (`order`) or classic order (`classic`) was checked again - by the background job, the back office's button or the CLI. `$check` is `describe()`: `status`, `ref`, `checkedAt`, `accepted`, `notVerified`. The tax of the document is not changed; react here to tell your accounting. |
| `onConfigboxPrepareVatIdCheckPanel` | `(&$view)` | A | The back-office panel (`ConfigboxViewAdminvatidcheck`) has its data; change `statusLabel`, `proofLine`, `nameMatches` or `recheckParams` before it renders. |

## Templates

| Template | What it shows | Override as |
|---|---|---|
| `adminvatidcheck/default` | The panel on the order, quote, address and customer screens: status, consultation number and date, "not verified", the name hint, **Check the VAT ID again** | `templates/adminvatidcheck/default.php` |
| `salesorder/vatidcheck`, `quote/vatidcheck`, `adminorder/vatidcheck`, `address/vatidcheck`, `admincustomer/vatidcheck` | Where the panel sits on each screen (`$this->vatIdCheckHtml`) | `templates/<view>/vatidcheck.php` |
| `cart/summary_vatid` | The customer's notice in the order summary - the cart's and the Commerce checkout's (there with `renderPartOf('cart', 'summary_vatid')`) - when VIES did not confirm the ID (`$this->summaryVatIdCheck`); an icon leads it (`.cb-vat-id-notice-icon`, a warning sign for "not valid", an info sign otherwise) beside `.cb-vat-id-notice-body` | `templates/cart/summary_vatid.php` |
| `commerce2quotepdf/lines`, `commerce2quotepdf/invoice` | The line `.cb-vat-id-check-line` with the consultation number on quote, order and invoice PDFs (`vatIdProofLine()`) | `templates/commerce2quotepdf/<part>.php` |

The button is wired in `configbox/admin` by its class `.trigger-vat-id-recheck` and the panel
`.cb-vat-id-check`; after the answer it replaces the panel and fires the bubbling DOM event
**`cbVatIdRechecked`** (`detail`: `status`, `message`) on the new one. It works after an XHR
injection too (delegated handler).

## Texts and settings

Every text is a `KText` key starting `VAT_ID_` - override it in `overrides.ini`. The settings
`vat_id_unverified_policy` and `vat_id_check_days` are ordinary properties of the settings model, so
`model_property_customization/config.php` can change their defaults or hide them.

## Proved by

`tests/specs/backend/vat-id-check.spec.ts`, VIES-09: a provider placed in the customization folder
answers for a prefix VIES does not know.
