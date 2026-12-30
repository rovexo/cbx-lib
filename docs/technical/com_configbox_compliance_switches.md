# Legal and tax switches (compliance wave, package S)

How the switches of **Settings › Legal and tax** and the setup assistant's country step work. Customizing them:
`docs/customization/com_configbox_compliance.md`. The AI's rule: `docs/customization/com_configbox_legal_and_tax_assistant.md`.

## Pieces

| Piece | Where |
|---|---|
| Features, groups, dependencies, country answers, recommendations, disclaimer, log | `helpers/compliancerules.php` (`ConfigboxComplianceRules`) |
| Country rules (data) | `helpers/data/compliance_rules.php`, plus `<customization>/compliance/country_rules.php` |
| Settings columns and the log table | migration `3.8.460` |
| Settings section, rows, dependency validation, pairing with the older mode columns, logging on save | `src/Store/Models/ConfigModel.php` (`addComplianceProperties`, `addComplianceSection`, `prepareComplianceSwitches`, `validateData`, `store`) |
| Row templates | `external/kenedo/properties/tmpl/complianceswitch.php`, `compliancesummary.php` (via `formTemplate`) |
| Dialogs, busy Save | `assets/javascript/adminComplianceSwitches.js`, `assets/css/compliance.css` |
| Setup assistant steps | `helpers/setupassistant.php` (`country`, `legal`, `eutax`, `invoices`, `privacy`, `accessibility`), `views/adminsetupassistant/tmpl/country*.php`, `legaltexts.php`, `accessibility.php`, controller task `storeCompliance` |
| Dashboard reminders | `helpers/setupchecks.php` (`legal-texts`, `compliance-*`) |

## The features and what "off" does

Nothing is deleted when a feature is off; on restores it as it was.

| Feature (key) | Setting | Off means |
|---|---|---|
| Checkout with legal texts for consumers (`legal_checkout`) | `legal_acceptance_required` | no acceptance box (existing behaviour of the setting) |
| Withdrawal button (`withdrawal`, needs `legal_checkout`) | `withdrawal_enabled` | button, page and mails gone (existing) |
| VAT-free sales to businesses in other EU countries (`eu_b2b_exemption`, EU stores) | `eu_b2b_exemption` (new, default 1) | `ConfigboxTaxTreatment::decideWithVatIdCheck()` answers standard; the VIES re-check job stops; the dashboard's VAT-ID warnings and the VAT reports menu (unless OSS is on) go |
| EU One-Stop Shop (`oss`, EU stores) | `oss_enabled` (new) + `oss_mode` | `ConfigboxOss::getMode()` answers off; `oss_mode` is kept, so on restores it |
| Tax-exempt customers (`tax_exemptions`) | `tax_exemptions_enabled` (new) | `ConfigboxTaxExemption::find()` finds none (tax is charged), no expiry warnings, menu entry, customer card and customer-group field hidden |
| Invoices for checkout orders (`invoices`) | `commerce_invoices_enabled` (new) + `commerce_invoice_mode` | `ConfigboxCommerceInvoice::getMode()` answers off; issued invoices stay downloadable |
| E-invoices (`einvoices`, needs `invoices`) | `einvoices_enabled` (new) + `einvoice_format` | `ConfigboxEInvoice::getActiveFormat()` answers none |
| Wait for cookie consent (`cookie_consent`) | `consent_required` | existing setting |
| Record who opens customer data (`staff_audit`) | `staff_audit_enabled` | existing setting |
| Ask before the AI chat (`ai_chat_consent`, AI add-on) | `ai_ask_consent` | existing setting |
| Second tax, data protection tools, accessibility | - | built in, no switch |

**Existing stores keep their behaviour** (3.8.460): `tax_exemptions_enabled` is 1 where an exemption exists, `oss_enabled`
1 where `oss_mode` is threshold or registered, `commerce_invoices_enabled` 0 where `commerce_invoice_mode` is off,
`einvoices_enabled` 1 where a format is chosen; `eu_b2b_exemption` is 1.

**Pairing with the mode columns** (`prepareComplianceSwitches`): setting a mode to off turns the switch off, turning the
switch on while the mode is off sets the default mode (OSS threshold, invoices when paid, e-invoice ZUGFeRD).

## Dependencies and the "required" warning

A dependent (withdrawal, e-invoices) cannot be on while its parent is off: `validateData()` refuses it ("Needs “X”.
Switch that on first."), the screen disables the switch and shows the reason. Turning a parent off asks once and names
the dependents; turning a dependent on offers to turn the parent on.

Turning off a feature the rules call **required** for the store's country (with its answers to who buys and where it
delivers) asks for a tick ("I have checked with my adviser"); the feature goes in `compliance_acknowledged`, and the
save logs `required_off` with the person in `#__cbx_compliance_log` - `adviser-confirmed`, also for the dependents that go
off with it, which the dialog names; `not-confirmed` for a save without the tick - (also `switch` for every change, `disclaimer` for
the wizard's tick, `profile` for the country step's answers).

## Presets

The country step shows the presets of the rules only on a new store whose country step was not saved yet and whose
switches nobody changed (`isRunningStore()`); any other store sees its current values, with "Recommended: on/off" where
they differ. Nothing is changed until the owner saves the step.

Whether a store is new is decided once, when the setup assistant first runs, and remembered in its state (`newStore`,
`ConfigboxSetupAssistant::isNewStore()`): a saved cart or a test order during the setup changes nothing. A store that was
upgraded (`seenVersion` from migration 3.8.520) or had placed orders before the assistant ran is not new.

## Platforms

Properties exist everywhere; `platforms` decides what shows. The invoice switches are not on Magento (the host makes
the invoices): the rows are left out there, `isSwitchable()` says no.
