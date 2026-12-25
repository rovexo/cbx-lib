---
description: "How the AI assistants treat the legal and tax switches - the explicit-yes rule, the refusal for features required by law, the event a store uses to decide differently, the disclaimer line and the Legal and tax guide pages a store can extend."
---

# The AI assistant on law and tax: switches, disclaimer, knowledge

> **Scope:** `ConfigboxComplianceGate` (`helpers/compliancegate.php`), the briefing's LAW AND TAX paragraph
> (`ConfigboxAdminAssistantHelper::getLawAndTaxBriefing()`), `cbx_get_store_health` → `legalAndTax`, the guide section
> `docs/admin-guide/legal-and-tax/` · **Audience:** developers customizing a store · **See also:**
> [Help customization](com_configbox_help_customization.md), [Events and observers](com_configbox_events_and_observers.md),
> [Language overrides](com_configbox_language_overrides.md)

The back-office assistant and every MCP client with a store key can change Settings. For the legal and tax switches
(Settings › Legal and tax) two rules hold, in code, not only in the prompt:

1. **Only on the administrator's explicit yes.** A change that switches a feature on or off through
   `cbx_update_entity` (entity `settings`) is refused unless the call carries `confirm_compliance_change: true` - the
   caller asserting that a human agreed, like `acknowledge_warnings` on imports. The refusal tells the model to explain
   and ask.
2. **Never off where the law requires it.** When the country rules (`ConfigboxComplianceRules::isRequired($feature,
   $country)`) mark the feature - or a dependent of it that is on - as required for the store's country, turning it
   off is refused even with the flag; the model gives the administrator the link to the switch instead, where the
   screen's own dialog asks for their confirmation and records it.

The admin screen does not go through the gate.

## The switches watched

| Feature key | Settings watched (off values) |
|---|---|
| `legal_checkout` | `legal_acceptance_required` (0) |
| `withdrawal` | `withdrawal_enabled` (0) - needs `legal_checkout` |
| `eu_b2b_exemption` | `eu_b2b_exemption` (0) |
| `oss` | `oss_enabled` (0), `oss_mode` (`off`) |
| `tax_exemptions` | `tax_exemptions_enabled` (0) |
| `invoices` | `commerce_invoices_enabled` (0), `commerce_invoice_mode` (`off`) |
| `einvoices` | `einvoices_enabled` (0), `einvoice_format` (empty) - needs `invoices` |
| `cookie_consent` | `consent_required` (0) |
| `staff_audit` | `staff_audit_enabled` (0) |
| `ai_chat_consent` | `ai_ask_consent` (0) |

A change between two "on" values (a different e-invoice format, OSS from "not registered" to "registered") is not a
switch and passes.

## Deciding differently: the event

`onConfigboxBeforeAgentComplianceChange(array &$decision)` fires for every switch an AI is about to flip, before the
gate decides. `$decision` holds `feature`, `setting`, `value`, `turnsOff` (bool), `required` (bool, from the country
rules), `requiredDependent` (a dependent feature that is on, required, and would go off with it, or empty), `confirmed` (bool), `country` (ISO code) and `refusal` (null). Set `required` to mark a feature required that
our rules do not (or the reverse), or set `refusal` to a sentence to refuse with your own words:

```php
<?php
// data/customization/custom_observers/OurLegalRules.php - plus a published connector row for the file
defined('CB_VALID_ENTRY') or die();

class ObserverOurLegalRules {

	public function onConfigboxBeforeAgentComplianceChange(array &$decision) {
		// Our lawyer wants the cookie consent on in every country we sell to
		if ($decision['feature'] === 'cookie_consent') {
			$decision['required'] = true;
		}
		// No AI changes invoicing here, yes or not
		if ($decision['feature'] === 'invoices') {
			$decision['refusal'] = 'Invoicing is set by our accountant. Ask Ms Berger.';
		}
	}

}
```

The spec `tests/specs/api/assistant-legal-and-tax.spec.ts` (LTX-05) installs an observer like this one.

## The disclaimer line

The briefing tells the assistant to end every law or tax answer - never a catalog answer - with the store's
**`COMPLIANCE_DISCLAIMER_AI`** text, word for word. Override it in `overrides.ini` like any text; an empty override
falls back to the shipped wording, so it can be reworded but not removed. The longer wordings
(`COMPLIANCE_DISCLAIMER_SHORT`, `_LONG`, `_TICK`) belong to the setup assistant and Settings.

## The knowledge

The assistant answers from the guide section **Legal and tax** (`docs/admin-guide/legal-and-tax/`) and the extended
pages it links, through `cbx_search_docs` / `cbx_read_doc`, which read the guide exactly as the back office's Help
does - so a store's customization can **shadow** a page (same path) or **add** its own pages in its help folder, and the
assistant reads those too. A store with its own legal advice (for example, a franchise's rules) adds a page there.
See [Help customization](com_configbox_help_customization.md).

`cbx_get_store_health` gives the figures the briefing asks for in `legalAndTax`: the store's country, the country
rules' last-checked date, each switch (setting, on, `requiredByLaw`, the parent it needs), the answers to "Who buys
from you?" and "Where do you deliver?", the One-Stop Shop threshold for EU stores, and this year's checkout orders
counted as consumers' and businesses' (by `ConfigboxWithdrawal::isConsumerOrder()`, so `onConfigboxWithdrawalIsConsumer`
changes this count too).

The assistant gets these figures with the reach "store settings" as well, without the rest of the store's health
(`ConfigboxMcpStoreSetupHelper::getStoreHealthScope()`), and with "catalog" only where the store lets it read the store's
health. An administrator who may not edit the settings does not get them through the reach. API keys need `system:read`.
