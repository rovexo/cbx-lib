---
description: "Change how CBX taxes: step into the rate, the treatment and the One-Stop Shop decision with events, add exemption types, change the VAT reports, and override the screens and document parts."
---

# Taxes: rates, the One-Stop Shop, exemptions and the VAT reports

> **Scope:** `ConfigboxTaxRates`, `ConfigboxTaxTreatment`, `ConfigboxOss`, `ConfigboxEuVatRates`,
> `ConfigboxTaxExemption`, `ConfigboxTaxReport`, `ConfigboxEcbRates` · **Audience:** developers customizing a store ·
> **See also:** [Tax treatment](../technical/com_configbox_tax_treatment.md) §7,
> [Set up taxes](../admin-guide/commerce/set-up-taxes.md), [Events and observers](com_configbox_events_and_observers.md)

Since CBX 4.2 these classes forward to service classes (for `ConfigboxTaxReport`: `Pricing\Tax\OssReturns`,
`EcSalesLists`, `TaxReversals`, `TaxReportCsv`): every call below works as before, and a store can replace
one of the services ([Service classes](com_configbox_service_classes.md)).

Everything below is changed from the customization folder (`data/customization/` on Joomla); no core file
is edited.

## Events

Register an observer as described in [Events and observers](com_configbox_events_and_observers.md) (§4, the
connector record). Arguments passed by reference (`&`) can be changed.

| Event | Arguments | Use it to |
|---|---|---|
| `onConfigboxResolveTaxRate` | `&$result` {`rate`, `components` (arrays: kind, name, rate, compound), `source`, `countryCode`}, `$taxClassId`, `$place` {countryId, stateId, countyId, cityId, countryCode, date, skip} | change the rate or its components for a place - a local surcharge, a rate from an outside service. Keep `rate` equal to `ConfigboxTaxRates::combine($result->components)` |
| `onConfigboxDecideTaxTreatment` | `&$result` (the treatment: `kind`, `exempt`, `taxationCountryCode`, `oss`, `exemption`, …), `$userRecord`, `$store` | decide differently who pays tax, or where |
| `onConfigboxOssThresholdStatus` | `&$status` {year, current, previous, threshold, exceeded, share, warn, countedAt, passedOn, previousPassedOn} | count sales made elsewhere (another shop, a marketplace) into the EUR 10,000 threshold; `passedOn` / `previousPassedOn` are the days (Y-m-d) the total passed it this year and last year, `''` when it did not |
| `onConfigboxOssGrossKeepFactor` | `&$factor`, `$taxClassId`, `$treatment` | change or switch off "same consumer prices in every EU country" for a class or a country |
| `onConfigboxGetTaxExemptionTypes` | `&$choices` [key => label] | add a kind of exemption |
| `onConfigboxFindTaxExemption` | `&$found` (null or the exemption), `$customerId`, `$groupId`, `$place` {countryCode, stateCode, date} | take exemptions from somewhere else (an ERP, a certificate service) |
| `onConfigboxBuildOssReport` | `&$report`, `$year`, `$quarter` | add or correct rows of the OSS return before it is shown and exported |
| `onConfigboxOssProvisionalRate` | `&$rate` {rate, date, source} or null, `$currency`, `$periodEnd` | supply the rate a return converts with while the ECB's rate of the period's last day is not published (default: the latest stored, `ConfigboxEcbRates::latestRate()`). The return stays marked provisional either way |
| `onConfigboxBuildEcSalesList` | `&$list`, `$year`, `$period` | the same for the EC Sales List. Each row has `customer` and `type` (`goods`; set `services` or `triangular` for supplies of yours that are), `unconfirmed` lists the orders left out because VIES did not confirm their VAT ID |
| `onConfigboxBuildTaxClassEuRates` | `&$table` {classId, category, rows[{code, name, countryId, standard, reduced[], categoryRate, validFrom, override, change}]} | change what the EU rates screen of a tax class shows (`ConfigboxEuVatRates::getClassTable()`) |
| `onConfigboxBeforeSetTaxClassEuOverride` | `&$request` {classId, countryCode, rate (null = back to the shipped rate)} | check or change a class's own rate for a member state before it is stored |
| `onConfigboxAfterSetTaxClassEuOverride` | `$classId`, `$countryCode`, `$rate` | react after it was stored or cleared |
| `onConfigboxAfterSetTaxClassEuCategory` | `$classId`, `$category` | react after a class was set to another EU rate category |
| `onConfigboxTaxReportReversalStatuses` | `&$statuses` (classic order status ids) | name the order statuses that reverse an order in the reports (your own "credited" status) |
| `onConfigboxTaxReportReversed` | `$docType` (`order` / `classic`), `$orderId`, `$when`, and for a refund of some lines `$taxes` (rate => taxable, tax) | react when an order was marked reversed for the reports, in whole or (a refund) in part |
| `onConfigboxTaxReportIsOffered` | `&$offered` (bool) | offer the tax figures where CBX leaves them out, or hide them: the VAT reports, tax exemptions (their screen and their switch in Settings and the setup assistant), the One-Stop Shop settings, their dashboard warnings and setup checks (`ConfigboxTaxReport::isOffered()`; `false` on Magento 2, where Magento computes the tax of the orders - the screens then refuse to open too) |

Code that records a refund reports it with `ConfigboxTaxReport::markReversed('order', $orderId)`.

**The rate is kept for the request.** `ConfigboxPrices::getTaxRate()` asks the treatment (and with it
`onConfigboxDecideTaxTreatment`) once per tax class and customer record: a product list of 1,000 products would
otherwise decide the same thing thousands of times. The key is the tax class, the setting `oss_mode` and the
customer record as it is (address, VAT ID, group: any change is a new key). CBX drops what it kept where its own
inputs change - a new VIES answer, the One-Stop Shop threshold counted again, a tax rate or exemption changed
(`ConfigboxTaxRates::forget()`, `ConfigboxTaxExemption::forget()`). An observer whose answer depends on something
else that can change within one request (a value in the session, an outside service) calls
`ConfigboxPrices::forgetTaxRates()` when it changes.

```php
<?php
// data/customization/custom_observers/LocalSurcharge.php - a 0.5 % local tax on top, as a line of its own
defined('CB_VALID_ENTRY') or die();

class ObserverLocalSurcharge {
	function onConfigboxResolveTaxRate(&$result, $taxClassId, $place) {
		if ($place->countryCode === 'US' && $place->cityId === 1234) {
			$result->components[] = array('kind' => 'secondary', 'name' => 'Local', 'rate' => 0.5, 'compound' => false);
			$result->rate = ConfigboxTaxRates::combine($result->components);
		}
	}
}
```

## File formats of the One-Stop Shop return

The VAT reports screen offers one export button per file format. Core ships two:

| Key | Class | File | What |
|---|---|---|---|
| `csv` | `ConfigboxOssExportFormatCsv` | `oss-return-2026-q4.csv` | the return as CBX shows it: period, country, rate, taxable amount, VAT, corrected period (`ConfigboxTaxReport::ossReportCsv()`) |
| `bzst` | `ConfigboxOssExportFormatBzst` | `OSS_<VAT ID>_2026Q4.csv` | the import file of Germany's BZSt online portal (BOP) for the OSS return - see below |

The set is open. Add a format by putting a class into the customization folder:

```php
<?php
// data/customization/oss_export_formats/austria.php - one file per format, named after its key
defined('CB_VALID_ENTRY') or die();

class CustomOssExportFormatAustria extends ConfigboxOssExportFormat {
	public function getKey() { return 'austria'; }
	public function getLabel() { return KText::_('MY_OSS_EXPORT_AT', 'Export for FinanzOnline'); }
	public function getFileName($report) { return 'oss-'.$report->year.'-'.$report->quarter.'.xml'; }
	public function getContentType() { return 'application/xml; charset=utf-8'; }
	public function render($report) {
		// $report: ConfigboxTaxReport::ossReport() - year, quarter, from, until, rows (country, rate, taxable, vat),
		// corrections (country, rate, period 'YYYY-Qn', taxable, vat - negative), totals, missingRates,
		// provisional, provisionalRates - see "Provisional returns" below
		return '...';
	}
}
```

The registry (`ConfigboxOssExportFormatRegistry`) reads `classes/oss_export_formats/<key>.php` (class
`ConfigboxOssExportFormat<Key>`) and `<customization>/oss_export_formats/<key>.php` (class
`CustomOssExportFormat<Key>`). A store's file with a key core ships is skipped with a log line - to change a
shipped format, extend its class under a key of your own and drop the original in the event. The base class
`ConfigboxOssExportFormat` has, besides `getKey()`, `getLabel()` and `render()`: `getDescription()` (a line under
the buttons, '' for none), `getFileName()`, `getContentType()`, `getPrefix()` (bytes before the content, e.g. a
BOM), `isOffered()` (false hides the button) and `getOrdering()` (core: csv 10, bzst 20). The event
`onConfigboxOssExportFormats` (`&$formats`, key => object) adds, replaces or drops formats in code. The download
is `index.php?option=com_configbox&controller=adminossreport&task=exportOss&export_format=<key>&year=…&quarter=…`.

**Provisional returns.** Until the ECB has published the rate of the quarter's last day (or the next day it
published one), a currency is converted at the latest stored rate and the return is **provisional**: nothing is
stored, every read converts again, so the return turns final by itself once the rate is there (read from the ECB
or entered by hand). What a format gets:

- `$report->provisional` (bool) and `$report->provisionalRates` [{currency, rate, date (of the rate used), dueDate
  (the period's last day)}]; each row, correction and refund has `provisional`, each `converted` source too, each
  entry of `$report->rates` as well;
- `ConfigboxTaxReport::provisionalCurrencies($report)` - the currencies as one line for people ("USD at 1.0707 of
  Dec 21, 2026", the day in the admin's date format, `KENEDO_DATEFORMAT_PHP_DATE`).

**Dates.** The screen and the files meant for people (`csv`) write every day in the admin's date format
(`KenedoTimeHelper::getFormattedOnly($day, 'date')`) and a quarter as "Q3 2026"; `$report->from`, `until`, the rates'
`date` and the corrections' `period` ("2026-Q3") stay machine forms for code, `data-period` and a format whose layout
an authority fixes (`bzst`).

Every download of a provisional return needs `confirm_provisional=1`: the screen asks first (part
`ossexportconfirm`, naming the currencies) and the server refuses the file without it. The file name then ends in
`-provisional` for every format, a store's own included. A format whose file can hold a remark writes one (`csv`:
a row "PROVISIONAL – do not file" right under the header); one whose layout an authority fixes (`bzst`) writes the
figures only. Parts: `ossprovisional` (the notice), `ossexportconfirm` (the confirmation); hooks
`[data-cb-oss-report][data-cb-oss-provisional]`, rows `[data-provisional]`, `.cb-ossreport-provisional-badge`.

**The BZSt file.** The BZSt offers no XML upload for the OSS return: its portal imports a CSV, format version
2.0, described at <https://www.elster.de/bportal/helpGlobal?themaGlobal=osseust_import> (read 2026-12-21). What
CBX writes:

- line 1 `#v2.0`, UTF-8 without BOM, comma-separated, LF line ends;
- record type 1 per member state of consumption (`1,AT`); Greece is `EL`;
- record type 3 per state and rate - supplies of goods and services from Germany:
  `3,AT,STANDARD,20.00,1000.00,200.00` (rate type `STANDARD` when the rate is the state's standard rate,
  else `REDUCED`; rate, taxable amount and VAT in EUR with two decimals);
- record type 6 per state and earlier quarter for corrections: `6,FR,2026,3,300.00,250.00` - state, year and
  quarter corrected, the VAT declared for it so far (the quarter's own figure changed by every correction reported
  since) and the corrected VAT (never below 0).

Not written: record types 2, 4 and 5 (supplies from a fixed establishment or warehouse in another member
state). A store that has them adds them in an own format (subclass `ConfigboxOssExportFormatBzst`). The quarter
and the year are chosen in the portal, the file holds only the figures.

## Two taxes on a line: the rounding

A rate of two taxes (GST + PST) is taxed tax by tax, each rounded to the cent on its own
(`ConfigboxTaxRates::taxOn()` / `parts()`; the rule and its sources are in
[Tax treatment](../technical/com_configbox_tax_treatment.md#the-rounding-one-tax-per-line)). `ConfigboxTaxRates` and
`ConfigboxPrices` are plain classes with public static methods: `ConfigboxPrices::getTaxes($taxClassId)` answers the
customer's combined rate and its taxes, `getLineTax($net, $taxClassId)` a line's tax. To change which taxes a place
charges, use the event `onConfigboxResolveTaxRate` (keep `rate` = `combine(components)`, or the line is taxed as one
tax at your rate).

## Data you can extend

- **EU VAT rates** (`ConfigboxModelEuVatRates`, entity `eu-vat-rate`) and **tax exemptions**
  (`ConfigboxModelTaxExemptions`, entity `tax-exemption`) are Kenedo models: add fields with
  `model_property_customization/euvatrates.php` / `taxexemptions.php` ([Extending stock models](com_configbox_extending_stock_models.md)).
- The second-tax fields of tax classes (`tax_name`, `tax2_name`, `tax2_rate`, `tax2_compound`,
  `eu_rate_category`) are ordinary properties of `ConfigboxModelTaxClasses`. `tax2_enabled` ("Add a second tax")
  is read from them and, switched off, clears them (`loadValue` / `storeValue`); `tax2_example` is the live example
  under them (a `note`, drawn as a blue info box `.alert-info.cb-tax2-example`). `tax2_compound` stays a boolean (0 =
  the net price, 1 = the net price plus the first tax) but shows as two worded radio buttons: the boolean property
  takes `'choiceLabels' => array('0' => ..., '1' => ...)` and draws them instead of the Yes/No switch - usable for a
  boolean of your own too. A place's rates (`taxclassrates`) show the same pair.
- The tax exemptions list shows "Customer or group" in one column (`ConfigboxModelTaxExemptions::getListWho()`), the
  issuing state beside the certificate number (`getListCertificate()`) and "Valid until" as a localised date
  (`getListExpiry()`); the EU VAT rates list labels its category column "Kind of rate" and dates "Valid from"
  (`ConfigboxModelEuVatRates::getListDate()`). Change a column with `listValue` in `model_property_customization/`.
- Settings: `oss_registered` (the Yes/No over `oss_mode`; a store still on `off` gets the three-way `oss_mode`
  instead) and `oss_registered_since` (before that day the EUR 10,000 threshold decides).
- **Codes picked from a list** - the property type `codelist` stores a comma-separated list of codes and shows a
  searchable multiple choice (Tom Select). The exemption's "Applies in" (`scope_countries`) and "Only in these states
  or provinces" (`scope_states`) use it with `'choices' => callable` (code => label). Use it for fields of your own,
  or give a stock one other choices in `model_property_customization/taxexemptions.php`.

## Templates and parts

Put a file of the same name in `templates/<view>/` ([Views & templates](com_configbox_overriding_views_and_templates.md)).

| View | Parts | What |
|---|---|---|
| `adminossreport` | `default`, `threshold`, `oss`, `ossexport`, `ossexportnotes`, `rates`, `ecsaleslist` | the VAT reports screen; `oss` the return with its quarter select (`$this->quarterChoices`), the "Converted from" column (`$this->convertedFrom($row)`) and the refunds of earlier quarters as negative rows (`$report->refunds`); `ossexport` the export buttons (`$this->exportFormats`), `ossexportnotes` the lines under them; `ecsaleslist` the EC Sales List with its period select (`$this->ecslChoices`) and the line on orders with an unconfirmed VAT ID (`ecsl_unconfirmed=1` shows them) |
| `admindashboard` | `ossthreshold` | the dashboard's threshold tile ("passed on …" from `$this->ossThreshold->passedOn`). Exemptions that expired or expire within 30 days are rows of the list "Waiting for you" (kind `taxexemptions`, detail part `queue_list`) since December 2026; the part `taxexemptions` is no longer drawn - see [The dashboard](com_configbox_dashboard.md) |
| `admintaxclasseurates` | `default`, `filters`, `table`, `row`, `footnote` | the EU rates of a tax class (Settings - EU rates per tax class); `row` draws one member state from `$this->row` and is also what the screen's script puts in after a save; `footnote` names the day of the shipped table (`$this->shippedDate`) |
| `admincustomer` | `taxexemptions` | a customer's exemptions |
| `commerce2quotepdf` | `lines` | the tax lines and the exemption note (`.tax-exemption-note`) of quote, order and invoice PDFs; on an invoice the first named tax carries the store's registration number for it (`$taxRate['registration']`, "GST no. …", from Store information - Tax registration number outside the EU; `addTaxRegistration()` is protected) |
| `commerce2checkout` | `summary` | the checkout's totals; a tax-exempt customer's line carries the certificate and "valid until" (`.commerce2-summary-exemption`) above the total |
| `cart` | `summary` | the tax lines of the cart (one per named tax) |

Styles: `.cb-ossreport-*`, `.cb-dash-oss*`, `.cb-dash-exemptions*`, `.cb-tax-second*`, `.cb-tax2-example`,
`.cb-taxclass-eurates-*`, `.cb-codelist` - low specificity, override them in `custom.css`.

## JavaScript

The module `configbox/adminOssReport` sets `.cb-ossreport-running` on the fetch form while the ECB rates are
read, and triggers the bubbling event `cbOssRatesFetchStarted` on it (`[data-cb-oss-fetch]`). The export buttons
(`[data-cb-oss-export="<key>"]`) get the same class while their file is fetched; the events `cbOssExportStarted`
(format key) and `cbOssExportDone` (format key, file name) bubble from the button. On a provisional return a click
shows the confirmation first (`cbOssExportConfirmShown`, format key); "Download anyway"
(`[data-cb-oss-export-confirmed]`) fetches the file with `confirm_provisional=1`. A reply that is not a file is
followed as a normal link, so the server's message shows. The period selects (`select[data-cb-autosubmit]`) send
their form when changed. It works on a full page load and after the view is injected by XHR.

`configbox/adminTaxExample` writes the example under the second tax ("Example on 100.00: GST 5.00 + PST 7.00 =
112.00. Compounded it would be 112.35.") into `[data-cb-tax2-example]` as the fields change; its sentences come from
the element's `data-text-*` attributes (the `TAX2_EXAMPLE_*` texts). It triggers `cbTaxExampleUpdated` (detail
{base, first, second, total, otherTotal}) on the line.

`configbox/adminTaxClassEuRates` drives the EU rates of a tax class: the class select (`[data-cb-eurates-class]`)
shows the chosen class, "Rate used for this class" (`[data-cb-eurates-category]`) saves at once (task
`admintaxclasseurates.setCategory`), an override field (`[data-cb-eurates-override]`) saves when left or on Enter
(task `saveOverride`, the answer carries the row drawn by part `row`), and `[data-cb-eurates-search]` filters the rows.
Events: `cbTaxClassEuRateSaved` (detail {country, row}) on the row, `cbTaxClassEuCategorySaved` (detail {category})
on the select. Both modules work on a full page load and after an XHR injection.

## Texts

Every text is a `KText` key (`OSS_*`, `EU_VAT_RATE*`, `EU_RATE_CATEGORY_*`, `TAX2_*`, `TAX_NAME_*`,
`TAX_EXEMPTION*`, `TAX_CLASS_EU_RATES_*`, `ECB_RATE*`, `EC_SALES_LIST_*`, `COMMERCE2_PDF_NAMED_TAX_*`, `TAX_NAMED_*`) - change them with
[language overrides](com_configbox_language_overrides.md).

**A domestic or standard sale with no VAT at all** (every product at 0 %, usually a product without a tax class) is not
called "VAT charged": `ConfigboxCommerceHelper::chargesVatButHasNone($kind, $totals)` decides it, and the tax treatment
line under the totals of orders and quotes (`getTaxTreatmentHtml($treatment, $class, $totals)`) says
`TAX_TREATMENT_ZERO_TAX` instead; the back office's buyer box says `BUYER_TYPE_ADMIN_PRICES_GROSS_ZERO` and
`BUYER_TYPE_ADMIN_NO_VAT_ID_ZERO`. A product imported without a tax class gets the store's default one
(`onConfigboxImportDefaultTaxClass`, see the events catalogue).

## Tested with a real customization

`tests/specs/backend/tax-oss-second-tax.spec.ts`, TAX-C-09, overrides `templates/adminossreport/threshold.php`.
`tests/specs/backend/legal-versions-oss-bzst.spec.ts` adds an export format from `oss_export_formats/` and
downloads it.
