# Legal and tax: country rules, switches and the setup assistant's country step

What a store can change about **Settings › Legal and tax** and the setup assistant's step **Your country and the law**
without editing core. How the feature works: `docs/technical/com_configbox_compliance_switches.md`. What the AI may
do with the switches: `com_configbox_legal_and_tax_assistant.md`.

## The country rules

The shipped rules are `helpers/data/compliance_rules.php`: per country (DE, AT, BE, FR, the rest of the EU, CH, GB,
CA, US) and a `default` profile for every other country ("no rules on file": everything is *your choice*). A profile
names, per feature, its level (`required`, `recommended`, `choice`, `not_needed`, `not_for_country`, `builtin`), the
line *why*, and optionally a `badge` text, a `preset` (0/1) and the variants `businessesOnly`, `consumersOnly`,
`homeOnly`. `extends` takes another profile's rules first (DE extends EU).

A required rule may name its source: `law` (e.g. "EU law"), `since` (`YYYY-MM-DD`) and `audience` (`consumers`,
`businesses` or `all`). The dialog that asks before a required feature is switched off composes its sentence from them -
"For a store in Germany that sells to consumers, EU law has required this since 19 June 2026."
(`ConfigboxComplianceRules::getRequiredText()`, keys `COMPLIANCE_REQUIRED_*`); without `law` it says that the law
requires it, followed by the *why*.

A profile may also carry `retention` - `array('years' => 10, 'note' => '...')`: what the privacy step presets for
"Keep orders for" and the line under it (`ConfigboxComplianceRules::getRetention()`). The `default` profile's applies
where a country has none.

And `withdrawal` - the consumer's right of withdrawal as the country's law sets it:
`array('periodDays' => 14, 'returnDays' => 14, 'refundDays' => 14, 'source' => '...')` - the least period, within how
many days the consumer sends the goods back, within how many days the store refunds, and the law
(`ConfigboxComplianceRules::getWithdrawalTerms()`). These figures go into the withdrawal policy template of the setup
assistant (with the store's own period and start), the standard text after a withdrawal (`WITHDRAWAL_AFTER_DAYS`), the
help of the period field (`WITHDRAWAL_PERIOD_LAW_HELP`) and what the back-office assistant reads before it drafts a
policy. A country without `withdrawal` gets those texts **without figures** (`WITHDRAWAL_AFTER_PROMPTLY`,
`SETUP_LEGAL_TPL_WD_EFFECTS_PROMPTLY`, no help line). The shipped data has it for the EU and the UK only.

**Figures are data, not words.** Periods, dates, amounts and rates are values of the profile, with their source in a
comment; a text takes them through sprintf placeholders (`%s`, `%1$s`), so every language states what the data says and
no language file holds a figure (`build/language-audit.py` reports a pack that writes one).

**Add or change a profile** in `<customization folder>/compliance/country_rules.php`. It returns an array of the same
shape and is merged over the shipped one with `array_replace_recursive`:

```php
<?php
defined('CB_VALID_ENTRY') or die();
return array(
	'profiles' => array(
		'BR' => array(
			'delivery' => array('home' => 'Within your country (%s)', 'region' => '', 'world' => 'Outside your country (%s)'),
			// Your adviser's figures, with the source - the texts take them from here
			'withdrawal' => array('periodDays' => 7, 'refundDays' => null, 'returnDays' => null, 'source' => 'Art. 49 CDC'),
			'rules' => array(
				'legal_checkout' => array('level' => 'recommended', 'why' => 'Brazil\'s consumer code (CDC) gives a right of regret.'),
				'withdrawal'     => array('level' => 'recommended', 'why' => 'Art. 49 CDC: a right of regret for purchases away from the store.'),
			),
		),
	),
);
```

`%s` in the delivery labels is the country's name; an empty label is not asked. Texts here are not run through
`KText` - write them in the store's language, or call `KText::_()` with a key of your own (`overrides.ini`).

**Event** `onConfigboxGetComplianceRules(array &$rules)` - after the data file and the customization file; change
the rules in code (e.g. from a service of your own).

## The features

`ConfigboxComplianceRules::getFeatures()` is the list of features (key, the setting that switches it, its parent,
group, default, title, text, `euOnly`, add-on, `offered`). `offered` is null or a callable that says whether this
platform offers the feature at all; a feature that is not offered is off and has no switch, no row on the country step
and no recommendation (`ConfigboxComplianceRules::isOffered()`). The shipped One-Stop Shop uses
`ConfigboxOss::isOffered()`, false on Magento, where the shop system taxes its own orders; it follows
`ConfigboxTaxReport::isOffered()` and so the event `onConfigboxTaxReportIsOffered`. So do the tax exemptions
(`tax_exemptions`): their switch is offered exactly where their screen (the menu entry, `admintaxexemptions`) opens, and a
store that answers the event with yes gets both, never one without the other. The legal checkout and the
withdrawal button use `ConfigboxComplianceRules::isOwnCheckout()`, false where the host shop owns the checkout
(Magento): its checkout and legal texts are the store's business there, and nothing in the setup assistant waits
for them. There `ConfigboxWithdrawal::isEnabled()` is false whatever the setting, the back-office order shows no
withdrawal or refund card, and the refund and withdrawal tasks refuse (`ORDER_HOST_CHECKOUT_NO_REFUNDS`): the host's
credit memo handles both. `ConfigboxComplianceRules::isFeatureOn()` - what the store's health, the AI's briefing and the
features themselves read - is off for a feature that is not offered, whose add-on is not licensed, or whose setting's
property says it is not for this platform (`platforms`): invoices and e-invoices on Magento, where the host makes the
invoices, whatever `commerce_invoices_enabled` holds. **Event** `onConfigboxGetComplianceFeatures(array &$features)` adds a
feature of your own - its `setting` must be a boolean property of the settings (add it with
`model_property_customization/config.php`), and a rule in your country profile gives it its level. The setup
assistant's list, the dependency check (`parent`), the logging and the AI gate then treat it like a shipped one.

One limit: the Settings screen places its rows while it builds the core definitions, before a store's own properties
are merged in, so it cannot draw your property as a row by itself. Give the property `'formTemplate' =>
'complianceswitch'` and a `complianceRow` array (the keys are listed at the top of `complianceswitch.php`), and a
`positionForm` inside the section. The section is moved in front of all others after the core definitions are built
(`ConfigboxModelConfig::addComplianceSection()`), so a store's field takes the moved number: the rows sit between
-9980 and -9911. The same holds for a field of your own in a group the section moved (legal checkout, OSS, VAT ID
check, invoices, e-invoices, data protection): `COMPLIANCE_POSITION_BASE` (-10000) + the group's index × 500 + the
offset from the group's start - see the docblock of `addComplianceSection()`.

**Event** `onConfigboxComplianceFeatureOff($feature, $countryIso, $required)` - after a save that turned a feature off
(`$required`: the rules call it required for the store, and the person ticked "I have checked with my adviser").

## Templates

| What | File (copy it into the customization folder under the same path) |
|---|---|
| A switch row on Settings › Legal and tax | `properties/tmpl/complianceswitch.php` |
| The top of that section (country line, disclaimer, the dialog's `<template>`) | `properties/tmpl/compliancesummary.php` |
| The country step | `views/adminsetupassistant/tmpl/country.php` |
| ... its "Where do you deliver?" | `views/adminsetupassistant/tmpl/country_delivery.php` |
| ... its list | `views/adminsetupassistant/tmpl/country_result.php` |
| ... one row of the list | `views/adminsetupassistant/tmpl/country_row.php` |
| ... the dialog | `views/adminsetupassistant/tmpl/compliance_dialog.php` |
| The legal step's table of legal texts | `views/adminsetupassistant/tmpl/legaltexts.php` |
| ... one row per text (its state badge: Written, Has gaps, Missing, Optional, …) | `views/adminsetupassistant/tmpl/legaltexts_rows.php` |
| ... the text editor dialog (its gaps warning `.cb-sa-legal-gaps`) | `views/adminsetupassistant/tmpl/legaltext_dialog.php` |
| The accessibility step | `views/adminsetupassistant/tmpl/accessibility.php` |
| The EU tax step's threshold box (this year's sales against EUR 10,000) | `views/adminsetupassistant/tmpl/eutax_threshold.php` |
| ... its "Your VAT ID" block (with the last VIES answer) | `views/adminsetupassistant/tmpl/eutax_vatid.php` |
| The invoices step's notes (the chosen format's line, Leitweg-ID, what Store information lacks) | `views/adminsetupassistant/tmpl/invoices_notes.php` |
| The privacy step's private-folders line | `views/adminsetupassistant/tmpl/privacy_folders.php` |

A step draws such a part next to one of its fields: `partsBefore` / `partsAfter` in the step's definition
(`ConfigboxSetupAssistant::getSteps()`, field name => part name), drawn only where that field is drawn, once. In an
overridden part, an element that should show only for some values of a field carries `class="cb-sa-shown-for" data-shown-for="<field>" data-shown-for-values='[...]'` -
`configbox/setupAssistant` shows and hides it with the field.

An e-invoice format describes itself in one line: `ConfigboxEInvoiceFormat::getDescription()` (a format of your own
in `einvoice/formats/` overrides it); the invoices step shows the chosen format's line.

A property can be drawn with a template of another name: `formTemplate` in its definition (Kenedo looks for
`properties/tmpl/<formTemplate>.php`, customization folder first). The switches use it; a store can use it for a
property of its own. The field's class then names the template, not the type (`property-type-complianceswitch`, not
`property-type-boolean`), so the type's own styles - written for its own markup - stay off it; style the field
through that class.

The back-office assistant panel has an intro line and questions of its own for legal and tax - over Settings, the
assistant's legal and tax steps and the guide's Legal and tax pages: in `views/adminassistant/tmpl/default.php` every
intro line and `.cb-assistant-suggestions` set names its screens in `data-suggestions-for` (JSON list of `controller`,
`controller:step` or `adminhelp:<guide folder>`; an empty list is the default). Override that template to change them or
add a context for another screen.

Amounts in these texts go through `ConfigboxOss::formatEuro()` / `getThresholdLabel()` - the store's currency format with
the euro sign, kept on one line; the texts carry a `%s` for them (keys ending in `_AMOUNT`).

## Script

`configbox/adminComplianceSwitches` drives the rows on both screens through these hooks: `.cb-compliance-row` with
`data-compliance-feature`, `-setting`, `-parent-setting`, `-title`, `-required`, `-required-text`, `-country`,
`-off-detail`, `-dependents` (JSON); the posted value is the hidden `.cb-compliance-value`, the visible switch is
`.cb-compliance-switch`; the texts are `data-compliance-texts` (JSON, `ConfigboxComplianceRules::getDialogTexts()`).
After a switch changed, the row fires the bubbling event **`cbComplianceSwitchChanged`** with `detail: {feature,
setting, on}`.

## Styles and texts

`assets/css/compliance.css`: `.cb-compliance-*` and `.cb-sa-*` classes and `--cb-*` tokens only - override in
`custom.css`. The badge colours are `.cb-compliance-badge--required` / `--recommended` / `--choice` / `--builtin`.

Every text goes through `KText` (keys `COMPLIANCE_*`, `SETUP_ASSISTANT_*`). The disclaimer (`COMPLIANCE_DISCLAIMER_SHORT`,
`_LONG`, `_TICK`, `_AI`) may be reworded in `overrides.ini`; an empty value falls back to the shipped wording, so it
cannot be removed.

## Tested with a real customization

`tests/specs/backend/compliance-switches.spec.ts` (CMP-05) installs a `compliance/country_rules.php` with a Brazil
profile and checks that the setup assistant lists its rules for a store in Brazil.

## Legal texts with places still to fill in

The templates mark what only the store knows with `<mark>[fill in]</mark>` (text `SETUP_LEGAL_FILL_IN`). A text saved
with such a place left is **not done**: its row says *Has gaps – fill in N places* (state `gaps`), the setup check
`legal-texts` names it ("Places still to fill in: …", `SETUP_CHECK_LEGAL_TEXTS_GAPS`), and saving it keeps the dialog
open with a warning (`SETUP_LEGAL_GAPS_WARNING`, shown in `.cb-sa-legal-gaps`). The text is stored all the same.

- `ConfigboxSetupLegalTexts::getGapCount($key, $languageTag = null)` - the places left in a stored text (every active
  language, or one); `countGaps($html)` counts them in any HTML (a `<mark>` holding the marker, or the bare marker);
  `describeGaps($n)` words the count (`SETUP_LEGAL_GAPS_DETAIL_ONE`, `SETUP_LEGAL_GAPS_DETAIL`).
- The save answer of `storeLegalText` carries `gaps` and `gapsWarning`; the event `cbx:legal-text-saved` on the
  dialog has `gaps` in its detail.
- All texts can be overridden in `overrides.ini`.

