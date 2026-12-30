---
description: Customize the invoices of Commerce orders, refunds and credit notes, and add an e-invoice format of your own (an open set) or hand e-invoices to a Peppol access point.
---

# Invoices, refunds and e-invoices

> **Audience:** developers of a store · **Scope:** Commerce orders (`#__cbx_order`) · **Since:** 3.8.410

What the store does is in the admin guide:
[Issue invoices](../admin-guide/orders/issue-invoices.md),
[Refunds and credit notes](../admin-guide/orders/refunds-and-credit-notes.md),
[E-invoicing](../admin-guide/orders/e-invoicing.md). This page names what a store can change without editing core.

## The pieces

| Piece | Class / file | What it does |
|---|---|---|
| Invoices of Commerce orders | `helpers/commerceinvoice.php` - `ConfigboxCommerceInvoice` | Issues (number, PDF, e-invoice), stores, mails and sends the invoice. |
| Refunds and credit notes | `helpers/orderrefund.php` - `ConfigboxOrderRefund` | Records refunds by line, feeds the tax reports, stores the credit notes. |
| E-invoice formats | `helpers/einvoice.php` - `ConfigboxEInvoice`, `einvoice/core/`, `einvoice/formats/<key>/format.php` | The neutral EN 16931 data and the formats that write it. |
| Partial tax reversals | `ConfigboxTaxReport::markReversed($docType, $orderId, $when, $taxes, $source, $sourceId)` | A refund of some lines as a correction of the OSS return. |

## Only what was paid

A refund can only give back money that came in. `ConfigboxOrderRefund::getPaidAmount($order)` is the order's total once it
is paid, else the sum of its payments with status `paid` (capped at the total); `getRefundableAmount($order)` is that
less what was refunded. `getRefusal($order)` says why nothing can be refunded (not paid yet: cancel the order instead;
or everything paid is refunded already) and is shown by part `refund` in `.cb-order-refund-refusal` instead of the form;
the withdrawal card shows it in `.cb-order-withdrawal-refund-none` instead of a refund deadline. `markRefunded()` refuses
a refund above the refundable amount (`ORDER_REFUND_MORE_THAN_PAID`). A withdrawal of an unpaid order tells the customer
there is nothing to refund (`WITHDRAWAL_AFTER_UNPAID`, `WITHDRAWAL_AFTER_UNPAID_DAYS`). To refuse more, use
`onConfigboxBeforeMarkRefunded` below.

## Events

| Event | Arguments | When |
|---|---|---|
| `onConfigboxBeforeIssueInvoice` | `$orderId, $userId` | Before the number is taken. Throw a `KenedoValidationException` to refuse (its message is shown). |
| `onConfigboxAfterIssueInvoice` | `$invoice, $orderId` | The invoice row, its PDF and e-invoice written. |
| `onConfigboxEInvoiceData` | `&$data, $document, $context` | The neutral EN 16931 array before a format writes it: add notes, a project reference, change a line. |
| `onConfigboxEInvoiceFormats` | `&$formats` | The formats found, keyed by key: remove one, reorder them. |
| `onConfigboxEInvoiceReady` | `$invoice, $format, $xml, $fileName` | The e-invoice is stored. **This is where a store sends it** - to a Peppol access point, a buyer's portal, the accounting software. |
| `onConfigboxBeforeMarkRefunded` | `$orderId, &$lineQuantities, &$details` | Before a refund is recorded. `$details`: refundedOn, note, reference, userId. Throw to refuse. |
| `onConfigboxAfterMarkRefunded` | `$refund, $orderId` | The refund with its lines, its tax reversal recorded. |
| `onConfigboxAfterRefundRemoved` | `$refund, $orderId` | A refund was taken back. |
| `onCbxBeforeCommissionDeducted` | `&$amounts, $order, $refund` | A refund is about to take a sales partner's commission back (setting `partner_refund_deduction`). `$amounts`: `commission` and `overage` in the order's currency; change them, or set both to 0 to book nothing. `$refund`: `source` (`refund`, or `host` for a credit memo of the shop), `reference`, `date`. More than is left of what was earned is never booked. |
| `onCbxCommissionDeducted` | `$amounts, $order, $refund` | The deduction is booked, inside its transaction: an exception takes it back. |
| `onConfigboxBeforeCreditNoteUpload` | `$refund, $path, $fileName` | Before a credit note PDF is stored. Throw to refuse the file. |
| `onConfigboxAfterCreditNoteUpload` | `$refund` | The credit note is stored. |
| `onConfigboxBeforeRefundMail` | `$refund, $order, &$recipient` | The mail "Tell the customer by e-mail". Set `$recipient` to null to send nothing. |
| `onConfigboxTaxReportReversed` | `$docType, $orderId, $when[, $taxes]` | A whole order or (with `$taxes`) part of it reversed for the tax returns. |

All are `KenedoObserver` events: a file in `custom_observers/` with a function of the event's name.

## Template parts

Each part can be overridden alone from `templates/<view>/<part>.php` in the customization folder.

| View | Part | Shows |
|---|---|---|
| `salesorder` (back office) | `invoice` | The invoice card: number, date, format, Issue invoice. Reads `$this->invoiceCard`. |
| | `invoice_menu` | The Invoice menu in the order's head (PDF, e-invoice XML). |
| | `refund` | The refund card: state, refunds, the form. Reads `$this->refundCard`. |
| | `refund_entry` | One refund (`$this->refundEntry`). |
| | `credit_note` | A refund's credit note: drop zone, progress, uploaded file with Replace and Remove. |
| | `refund_form` | Mark as refunded: the line table, date, note, reference, e-mail. |
| `commerce2order` (customer) | `refund_notice` | What was refunded, above the lines. |
| | `documents` | Invoice (PDF), E-invoice (XML), Credit note (PDF). Reads `$this->documents`. |
| `commerce2customer` | `buyer_reference_card` | The customer's own buyer reference (Leitweg-ID). |
| `commerce2quotepdf` | `invoice` | The invoice PDF itself (shared with the classic invoices; `invoice.kind` is `commerce` for these). |
| `emailcommerceinvoice` | `default` | The mail with the invoice. |
| `emailcommercerefund` | `default` | The mail about a refund. |

The styles hang on classes (`.cb-order-refund-*`, `.cb-order-credit-note*`, `.cb-invoice-menu`, `.commerce2-order-documents`,
`.commerce2-order-refund-notice`) - change them in `custom.css`. The back-office behaviour is `configbox/adminOrders`
(`initSalesOrderOnce`): forms with `data-cb-busy-form` show they are working, `data-cb-confirm` asks first, the
refund table updates its amounts and fires `cbRefundAmountsChanged` (detail: total, full), a credit note upload fires
`cbCreditNoteState` (detail: state - `uploading`, `saving`, `done`, `error`) on `.cb-order-credit-note` at each step and
`cbCreditNoteUploaded` (detail: status, stored) before the page reloads. The credit note shows one state at a time: its
`data-credit-note-state` (`empty`, `uploaded`, `uploading`, `saving`, `done`, `error`) decides in `admin.css` which parts show.
The progress text takes its words from the `data-label-start` (no percentage yet), `data-label` (`%s %%`),
`data-label-saving` (the file is through, 100 %) and `data-label-done` attributes of part `credit_note` - texts
`ORDER_CREDIT_NOTE_UPLOADING_START`, `ORDER_CREDIT_NOTE_UPLOADING`, `ORDER_CREDIT_NOTE_SAVING` and
`ORDER_CREDIT_NOTE_UPLOADED`, overridable in `overrides.ini`.

## Data

- The buyer reference (EN 16931 BT-10, the Leitweg-ID) is a property of the customer (`ConfigboxModelParty`), the
  company (`ConfigboxModelCompany`, an application field - the store decides whether the application form asks it) and
  the order (`ConfigboxModelSalesOrder`). The invoice takes the order's, else the customer's, else the company's.
- The settings (`commerce_invoice_mode`, `einvoice_format`, `einvoice_customer_download`, `peppol_participant_id`) are
  properties of `ConfigboxModelConfig` stored in `#__cbx_config_invoicing` (old name `#__configbox_config_invoicing`).
- Tables: `#__cbx_invoice` (one per order, never deleted), `#__cbx_order_refund` + `#__cbx_order_refund_line` (per
  refund, per line: quantity, net, tax, rate), `#__cbx_tax_reversal` (what a refund took back, per rate and date).
- Files: `<customer data>/private/invoices` (PDF, XML) and `<customer data>/private/credit_notes` - private folders
  the web server must not serve.
- Privacy: area `refunds` of `ConfigboxPrivacy` - the export carries invoices, refunds, credit notes and their files;
  anonymising keeps them (tax records).

## Add an e-invoice format

The formats are an open set. A store adds one - or replaces a shipped one under the same key - as
`einvoice_formats/<key>/format.php` in the customization folder, defining `ConfigboxEInvoiceFormat<Key>` (the key with
its first letter capitalised):

```php
<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxEInvoiceFormatMyerp extends ConfigboxEInvoiceFormat {

	public $key = 'myerp';

	public function getLabel() {
		return KText::_('MY_ERP_FORMAT', 'My ERP (JSON)');
	}

	public function getFileName(array $data) {
		return 'invoice-'.$data['number'].'.json';
	}

	public function getMimeType() {
		return 'application/json';
	}

	/** $data: ConfigboxEInvoiceData::fromDocument() - seller, buyer, lines, taxes, totals, payment ... */
	public function build(array $data) {
		return json_encode($data, JSON_PRETTY_PRINT);
	}
}
```

It appears in **Settings › E-invoicing › E-invoice format**. To write CII or UBL, extend `ConfigboxEInvoiceCii` or
`ConfigboxEInvoiceUbl` and return your guideline / customization IDs (`getGuidelineId()`, `getCustomizationId()`,
`getProfileId()`); return a message from `getProblem($data)` for an invoice the format cannot carry. A format that
belongs inside the PDF returns `true` from `isEmbedded()` and its XMP from `getXmpRdf()` (see the Factur-X format).

## Send e-invoices through Peppol (or anywhere else)

CBX makes Peppol BIS Billing 3.0 XML; it does not send it - that needs a contract with a Peppol access point provider.
Send it from `onConfigboxEInvoiceReady`:

```php
<?php
// custom_observers/peppol_send.php
function onConfigboxEInvoiceReady($invoice, $format, $xml, $fileName) {
	if ($format->key !== 'peppol') {
		return;
	}
	// POST $xml to your access point's API here and keep its message id
}
```

## Checking e-invoices

`build/validate-einvoice.sh <file>...` (development only, not shipped) runs the official validators in Docker: Mustang
for ZUGFeRD / Factur-X PDFs (PDF/A-3 and the XML), the KoSIT validator with the XRechnung configuration for XML
(XSD, EN 16931 and the XRechnung rules). The Peppol BIS schematron of OpenPeppol is not part of it.

## Limits

- **EN 16931 knows VAT only.** An invoice with a second tax that is not VAT (GST + PST in Canada) gets its PDF but no
  e-invoice; the order's invoice card says why.
- Refunds are recorded for Commerce orders; classic-checkout orders keep their status-based handling.
- WordPress and Magento need the same glue as Joomla for the settings, the order screens and the customer area (the
  component code is shared; see the release notes of each platform).
