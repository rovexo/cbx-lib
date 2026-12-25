# PDF documents and output values

> **Scope:** how ConfigBox makes its PDFs (quotation, manufacturing slip, invoice, production sheet,
> the Commerce 2 quote and order documents, notification attachments), how their header and footer are
> drawn, and how a selection's output value gets into a page, a mail or a PDF · **Last reviewed:**
> 2026-12-13

---

## 1. The rules

1. **An output value is text.** `ConfigboxQuestion::getOutputValue()` returns what a person reads -
   for a text box that is what the customer typed. Every page, mail and PDF escapes it before printing
   it. A question type that really returns markup says so with `outputIsHtml()` (section 3).
2. **dompdf runs no code and fetches nothing.** PHP and JavaScript are off, `<script>` elements are
   stripped from the HTML before dompdf sees it, remote access is off, and dompdf reads local files
   from the component and the data folders only. A picture the HTML names by the site's own address
   is read from its file instead (`localizeUrls()`); a picture on another server is not drawn.
3. **The page decoration is PHP code, not HTML.** Header, footer, fold lines and page numbers are drawn
   on every page by the view's `header_footer` template through a dompdf page callback.

### Why (December 2026)

Until then the order record (`views/position`) printed a text answer as HTML, and dompdf ran with PHP
enabled because the decoration was a `<script type="text/php">` block in the PDF's HTML. Verified on
the old build with a canary file in the web container's `/tmp`:

| Who | What they did | What happened |
|---|---|---|
| a guest | typed `<script type="text/php">…</script>` into a text box, put the line in the cart, clicked *Request quotation* (the PDF download) | the PHP ran on the server |
| a guest | the same block as the *comment* of a quotation request, on a store with a quotation notification (status 11 attaches the quotation PDF) | the PHP ran on the server while the mail was made - nobody had to open anything |
| a back-office user | opened the order, or its manufacturing slip | the guest's `<b>`, `<img onerror=…>` and script were live in the admin's page; the slip ran the PHP again |
| the customer, the shop | the cart page, the order mails | the markup was live |
| an assistant over the storefront MCP server | set such an answer on a line of the store's classic cart (`cbx_shop_set_selection`, `cbx_shop_add_to_cart`) | the same as the guest, once someone requested the quotation or the slip of it (read from the code, not tested; no MCP tool makes a classic quotation or order itself) |

The Commerce 2 documents (`views/commerce2quote`, `commerce2order`, `commerce2quotepdf`) escaped
already: an answer set over MCP into a Commerce 2 quote never reached a live sink.

The old decoration also wrote the store's details (admin data) into the PHP source dompdf evaluated;
a quote character in the shop name broke the footer, and anything more ran as code.

---

## 2. Making a PDF

```php
$domPdf = ConfigboxDomPdfHelper::render($html, $decorationView);  // strips scripts, renders, decorates
$domPdf->output();   // or ->stream($name, ...)
```

`helpers/dompdf.php`:

| Method | Does |
|---|---|
| `render($html, $decorationView = null, $dpi = self::DPI)` | a configured dompdf, `loadHtml(localizeUrls(stripScripts($html)))`, `render()`, and - given a view - the page decoration |
| `getDomPdfObject()` | the configured dompdf alone: PHP off, JavaScript off, remote off, chroot = `getChrootFolders()`, A4 portrait, fonts cached in the store's private data folder |
| `stripScripts($html)` | removes every `<script>…</script>` and neutralises an unclosed `<script` |
| `localizeUrls($html)` | `src`/`href` attributes and CSS `url()` values that name a file by the site's address (store and customer data folders, the component's and the customization's assets; absolute, root-relative or by the other scheme) point at the file on disk instead - only when the file exists |
| `addPageDecoration($domPdf, $view, $template = 'header_footer')` | registers a `page_script` callback that renders the view's template on every page |
| `getChrootFolders()` | real paths of the component, its assets, the customization folder and its assets, the customer and store data folders |

Callers: `ConfigboxModelQuotation::createQuotation()` (decorated by its own view),
`ConfigboxInvoiceDocument::render()` (the invoice - see [The invoice](#the-invoice); decorated by the
`commerce2quotepdf` view), `ConfigboxControllerAdminorderslip::display()` (the slip view), the
production sheet in `ConfigboxControllerAdminorders::materialsPdf()` and
`testautomation::materialsPdf()` (decorated by the slip view the materials view prepares as
`$pageDecorationView`), `Commerce2QuoteDocument::getPdf()` / `getOrderPdf()` (decorated by the
`commerce2quotepdf` view: the footer only, the letterhead is in its HTML) and the notification
attachments (`observers/Notifications.php`; no decoration).

### Tax: the rate next to the amount

Every document with prices states the tax **per rate** and names the rate - an invoice must. The rates
come from the document's frozen data, never from the current tax settings:

- **Legacy** quotation and the order overview in mails (`views/record`): one row per rate of
  the order record's `taxSummary` ("Plus 19% tax" / "Incl. 19% tax"), each line with its own rate in
  brackets; net or gross after the frozen group's `b2b_mode`.
- **Commerce 2** quote and order (`views/commerce2quotepdf`, `lines.php`): the document's
  `totals.taxes` - the frozen tax-rate rows summed per rate (`Commerce2QuoteService::getTaxesByRate()`,
  with `taxable`, the net taxed at the rate), highest first in `$this->taxRates`: the same figures the
  quote and order pages, the admin views, REST (`taxes`) and MCP show. A partner's customer copy sums
  its repriced lines per rate instead (`Commerce2QuoteDocument::atCustomerPrices()`). The invoice, built
  from a classic order, groups its lines' rate / net / tax (with one rate the row takes the tax total). Each line names its rate when
  the document has several. B2B (`$this->b2b`): net lines, "Net total", one "Plus x% tax" row per
  rate, "Total". B2C: gross lines (net + the line's frozen tax), "Total including tax", then one
  "Incl. x% tax" row per rate. The customer party's account group decides (`b2b_mode`); no account =
  the store's default customer group; a sales partner's own copy is always B2B.

- **The invoice** is rendered by `commerce2quotepdf` but made from a classic order, so it has no
  frozen tax-rate rows: the view sums its lines (positions, the discount per rate, coupon, delivery,
  payment fee) per rate (`getTaxRates()`); a VAT-free invoice has no tax rows.
- **Every place that reprices lines rebuilds the tax per rate from them.** The price release
  (`Commerce2QuoteService::release()`) updates each repriced line and its frozen tax-rate row and then
  rebuilds the quote's `tax_breakdown` JSON with `Commerce2FreezeService::buildTaxBreakdown()` - one entry
  per rate `{jurisdiction, name, rate, taxable, amount}` from the lines; the freeze (new document, lines
  added to a quote) uses the same builder, and the order made from a quote copies its lines, rows and
  breakdown. Until December 2026 the breakdown was one aggregate entry that the release only corrected
  for a one-rate quote; nothing read it, but it is per rate now (`frontend/commerce2-tax-per-rate.spec.ts`).
- **The net amount per rate.** Every Commerce document's tax row names the net amount the rate is
  charged on, as an invoice must (§ 14 (4) Nos. 7 and 8 UStG Germany, § 11 (1) UStG Austria): B2B "Plus 19% tax
  on 2,020.00 EUR" (`COMMERCE2_PDF_TAX_PLUS_ON`), B2C "Incl. 19% tax on net 2,020.00 EUR"
  (`COMMERCE2_PDF_TAX_INCL_ON`); the amount is `$taxRate['taxable']`, the sum of the lines' net totals
  at that rate.

### One set: the shared view, A4, 150 dpi

Every store PDF - legacy quotation, order slip, production sheet; Commerce 2 company quote, sales
partner quote, the copy for the partner's customer, order; the invoice (a Commerce document since
December 2026) - prints the templates of one view,
`views/pdfdocument` (`ConfigboxViewPdfdocument`): `styles` (the page, the type scale, the letterhead
and block CSS) and `letterhead` (logo left, the store's name, address and contact right, first page).
A document's view gets one with `KenedoView::getView('ConfigboxViewPdfdocument')->setStore($storeId)`
as `$this->pdfDocument`; its own stylesheet comes after the shared styles and adds only what is
particular to it (the line tables). Override the two templates in the customization to restyle every
document at once.

- **Paper:** A4 portrait (595.28 × 842 pt), set in `ConfigboxDomPdfHelper::getDomPdfObject()`. Until
  December 2026 every PDF came out on US Letter: the options went in through `setOptions()`, and dompdf
  reads the paper size in its constructor only.
- **Resolution:** `ConfigboxDomPdfHelper::DPI` = 150 (dompdf's default was 96). It decides how many CSS
  pixels make an inch, so the PDF stylesheets are in pt/mm and the position picture's size is pinned
  in pt - the layout does not move with it. Pictures are embedded with all their pixels either way;
  what makes them sharp is pixels per printed inch: the demo logo prints at about 300 ppi, a product
  picture of 800 px at 300 pt wide at 192 ppi. The order notification attachments (a store's own
  templates, written in px) keep `DPI_LEGACY` = 96.
- **Margins:** `@page` 18 mm top, 15 mm sides, 36 mm bottom (the footer). dompdf gives the @page margin
  to the `html` element - a stylesheet that zeroes `html`'s margin takes the page margins away.

### The address blocks

Every document opens with the same two-column grid. Left: the parties - "Customer" (legacy documents,
Commerce 2 company quote and order), "Sales partner" plus "For customer" (a partner's own copy),
"Offered by" plus "Quote for" (the copy for the partner's customer). Right: a "Details" block (number,
date, valid until, reference, cost centre, approved by, contact details on the legacy documents) and, on
Commerce 2 documents with a delivery address, a delivery block below it. A block is `.party-block`
(light grey, dark rule on the left, 9 pt, line height 1.55, a small upper-case `.block-label`); the
details block adds `.data-block` (lighter grey, lighter rule). The key column of a details table is
`width: 1%` with `nowrap` - it takes the width of its longest key, so long values (an e-mail) keep the
room. Names: `ConfigboxCountryHelper::getAddressNameLines($person, $company)` gives the person and the
company once each, never the company twice. The CSS is the shared `pdfdocument/tmpl/styles.php`
(`.parties`, `.party-block`, `.data-block`, `.block-label`, `.meta`; the legacy templates carry these
classes beside their own); the Commerce 2 details column is `commerce2quotepdf/tmpl/meta.php`.

### The configuration code

A product with a code generator (Product → Configuration code) gives every order line a code such as
`CT-OAK-ABS-BLK-900` (`ConfigboxConfigurationCodes`, helpers/configurationcodes.php; guide:
[Configuration codes](../customization/com_configbox_configuration_codes.md)). It is frozen with the line: Commerce 2 in
`#__cbx_quote_line` / `#__cbx_order_line.configuration_code`, the legacy checkout in
`#__cbcheckout_order_positions.configuration_code` (since 3.8.70; older orders have none). The setting
**Show the configuration code to customers** (`show_configuration_code`, Settings → Quote and order pages, off by
default) prints it as "Configuration code: …" under the line's title in the cart, on the quote and order pages, on every
PDF and in the order overview and position blocks of the order mails (`record` and `position` views).
The back office always shows it, and says why where it could not be made.

### The issue date

Every document prints the date it was **issued** under "Issue date" (`COMMERCE2_PDF_ISSUE_DATE`: de
Ausstellungsdatum, fr Date d'émission, es Fecha de expedición, it Data di emissione, nb Utstedelsesdato,
sv Utfärdandedatum - the wording of § 14 (4) No. 3 UStG, § 11 (1) UStG and Art. 226 (1) of Directive
2006/112/EC) - a stored time, the same on every render, never "now":

| Document | Issue date |
|---|---|
| Commerce 2 quote | `released_at` - when its prices were released; a quote priced at once: `created_at` (`ConfigboxViewCommerce2Quotepdf::issuedAt()`) |
| Commerce 2 order confirmation | `created_at` - when the order was placed |
| Invoice | `released_on` of the invoice row, passed to the renderer by `generateInvoice()` (`writeInvoice()` has no "now" default any more) |
| Legacy quotation | the moment `ConfigboxModelQuotation::createQuotation()` made the stored file, the same value as the record's `created_on` (`$view->issuedOn`) |

### The language of a Commerce quote or order

A Commerce 2 quote (every copy: the buyer's, the store's, the partner's copy for its customer) and an
order confirmation are written in the language of the document's **customer**, whoever asks for it: the
customer, the sales partner who raised it ("PDF for me" included), the store's staff in the back office or
on the pricing page. Texts, numbers, dates, the tax's name and the store's country follow that language.

`Commerce2QuoteDocument::inCustomerLanguage($type, $id, $fn)` (`helpers/commerce2quotedocument.php`)
does it, around `getHtml()`, `getPdf()`, `getOrderHtml()` and `getOrderPdf()`, so the HTML answer
(`document_format=html`) and the PDF agree:

1. It reads the document's `customer_party_id` (`#__cbx_quote` or `#__cbx_order`).
2. It takes the language of that party's shop account (`ConfigboxCommerce2CustomerMail::getLanguageOfParty()`:
   the first `language_tag` of the party's `#__configbox_users` rows that is not empty).
3. It switches with `KText::setLanguage()` only when that language is one of the store's active languages
   (`KenedoLanguageHelper::getActiveLanguageTags()`) and differs from the current one, and it forgets the
   store records (`ConfigboxStoreHelper::forgetStoreRecords()`) on the way in and out, as
   `ConfigboxInvoiceDocument::inOrderLanguage()` does for the invoice.

A customer without an account language - a partner's customer, who has no login, or an older account -
and a language the store no longer offers leave the document in the language of the page it was asked
from, as before December 2026. A template of `commerce2quotepdf` reads its texts with `KText` as usual and
gets them in that language.

### The invoice

The invoice of a classic-checkout order (`#__cbcheckout_order_records`) is a Commerce document: one
class makes it, `ConfigboxInvoiceDocument` (`helpers/invoicedocument.php`), and the
`commerce2quotepdf` view renders it with its `invoice` template - so it has the quote's and the order
confirmation's letterhead (`head.php`), line table and totals (`lines.php`) and footer
(`header_footer.php`). Until December 2026 it had a view of its own (`views/invoice`, the `record`
view's order overview as its body, `pdf-invoice.css`); see the
[breaking changes log](../migration-to-cb4/breaking-changes-log.md).

```php
$invoice = ConfigboxInvoiceDocument::render($orderId, $invoiceNumber, $invoiceDateUtc); // ['html', 'pdf']
```

| | |
|---|---|
| `render($orderId, $number, $date)` | HTML and PDF, in the order's language (`inOrderLanguage()`); nothing stored |
| `getView($orderId, $number, $date)` | the prepared `ConfigboxViewCommerce2Quotepdf` (layout `invoice`), in the current language |
| `asDocument($orderRecord, $number, $date)` | the order record in the quote projection's shape, plus `invoice` (number, date, deliveryDate, orderId, orderDate, customerNumber, paymentMethod, paidOn, paymentKind, paymentDays, dueDate, taxExempt, taxNote, customerVatId, sellerVatId) and `b2b`; the tax treatment is the order's recorded one (`ConfigboxTaxTreatment::forOrder()`) |
| `inOrderLanguage($orderId, $fn)` | runs `$fn` in the language of the order's customer (`#__cbcheckout_order_users.language_tag`), forgetting the order and store records before and after - also used for the invoice e-mail |

Callers: `ConfigboxModelInvoice::writeInvoice()` (the stored file; `generateInvoice()` numbers it, takes
the release time as the invoice date, stores the row with that `released_on` and mails it when
`send_invoice` is on) and `testautomation::legacyDocumentHtml(document=invoice)` (the same path, nothing
stored). Storage and download are unchanged: `<customer data>/private/invoices/<number>_<unique>.pdf`,
the row in `#__cbcheckout_order_invoices`, `controller=invoice&order_id=…` sends it as
`Invoice_<number>.pdf`.

**The lines.** Each position at its regular price before discounts (title, SKU, configuration code when
`show_configuration_code` is on, the selections that show in overviews - the answer's title or the
customer's text, an upload as its file name; escaped by the template), then the order's discount as one
line per tax rate it falls under, the coupon, delivery and the payment fee (a fee of 0 is left out) - each
with its frozen rate and tax. The lines' net and tax add up to the order's payable amount, which is the
total. Net or gross: the frozen group's `b2b_mode` (`ConfigboxPrices::groupShowsNet()`); a tax-exempt
order is always shown net. The view takes the store, the time zone (the customer's,
`ConfigboxTimeZoneHelper::getCustomerZoneName()`) and the net/gross mode from the order, not from the
request.

**How it asks for the money** (`ConfigboxInvoiceDocument::paymentKind()`, from the order's paid state and
the connector of its payment method): `paid` - "Paid in full on <date> by <method>. Thank you.";
`cash_on_delivery` (connector `cashondelivery`) - "Payable in cash on delivery: <amount>."; `transfer`
(connector `banktransfer`, or a payment provider whose flow is payment instructions - the Swiss QR-bill,
a voucher: `ConfigboxPaymentFlow::INSTRUCTIONS` of the order's newest ledger payment, else of the chosen
method's provider) - "Please transfer <amount> by <due date> …", "Payment terms: N days net."
(`invoice_payment_days`; without days: "on receipt") and the store's bank account (holder, bank, IBAN,
BIC from Store information - also in the footer, repeated next to the request on purpose); anything
else (no method, an online payment that did not complete) - the neutral "Amount due: <amount>. Please
quote the invoice number …". Until 2026-12-13 every unpaid invoice asked for a transfer.

**Page breaks.** The totals table sits in `.totals-block` with `page-break-inside: avoid` (dompdf honours
it on the block): a long invoice moves the whole totals block to the next page instead of leaving
"Total" alone there; each payment note is kept whole too.

**What an invoice must say** (§ 14 (4) UStG Germany, § 11 (1) UStG Austria) and where it is:

| Requirement | On the invoice |
|---|---|
| Name and address of supplier and customer | letterhead and footer (Store information); Customer block (billing address) |
| VAT ID of the supplier | letterhead and footer (`shopuid`) |
| VAT ID of the customer (required in AT above EUR 10,000, and for intra-Community supplies) | Customer block ("VAT ID: …"), and in the exemption note |
| Invoice date ("Ausstellungsdatum") | Details: Issue date (`COMMERCE2_PDF_ISSUE_DATE`; = `released_on`, set once when the invoice is released, the customer's zone; the stored file is what every download and mail sends, it is never rendered again) |
| Sequential invoice number | Details and title: prefix + serial (`getNextInvoiceSerial()`, one above the highest for the prefix) |
| Quantity and description of the goods | the lines, with configuration and code |
| Date of supply | Details: Delivery date. No delivery date is recorded for a classic order; the invoice date is printed (the invoice is released when the order is paid or cleared). A store that delivers later uses "After Manual Upload" for those orders. |
| Net amount per tax rate, rate, tax amount | one tax row per rate with its net amount; lines name their rate when there are several |
| Reductions agreed in advance | the discount and coupon lines |
| Note on a tax exemption | intra-Community supply (Art. 138 Directive 2006/112/EC, both VAT IDs) when the goods go to another EU member state and the customer has a well-formed VAT ID of its billing country; export (Art. 146) for a delivery outside the EU. Whether tax is charged at all is the order's recorded treatment (`ConfigboxTaxTreatment::forOrder()`, since 3.8.180 - see [Tax treatment](com_configbox_tax_treatment.md)); a domestic sale is taxed, VAT ID or not, and carries no note. An order placed before 3.8.180 keeps the old flag-based note (`legacyExemptionKind()`). |
| Payment terms (not required by law) | paid: "Paid in full on … by …"; open: the amount and the due date (setting `invoice_payment_days`, 0 = on receipt); bank details in the footer |

Not covered: credit notes and cancellation invoices (the store issues none - accounting does), invoices
for Commerce orders (they get an order confirmation; there is no Commerce invoice), recurring prices
(a classic recurring position prints its one-off price only), and the reverse-charge note for services
under § 13b UStG (the store sells goods).

### The library

**dompdf 3.1.6** (since December 2026; 1.2.2 before), the release package as published, unchanged, in
`external/dompdf-3.1.6/` (`ConfigboxDomPdfHelper::DOMPDF_DIR`). Licences: dompdf LGPL-2.1,
php-font-lib LGPL-2.1+, php-svg-lib LGPL-3.0+, masterminds/html5 and sabberworm/php-css-parser MIT -
the licence files ship in the folder. Fonts: the 14 PDF core fonts and DejaVu (Sans, Serif, Mono)
come with it; font metrics are cached in `data/store/private/dompdf` (3.x writes `.json` metrics
there; the 1.x `.php` ones are simply no longer read). To upgrade: unpack the release zip next to it,
change `DOMPDF_DIR`, remove the old folder and render every document type.

The 1.x → 3.x API the component uses did not change (`Options` setters, `loadHtml`, `render`,
`output`/`stream`, `getCanvas()->page_script()`, the canvas drawing calls). What changed in effect:
remote access is off now (see the rules above).

### The page decoration

`views/{quotation,adminorderslip,commerce2quotepdf}/tmpl/header_footer.php` - a template like
any other, so an override in the customization applies. The stock templates are one call:
`$this->pdfPage->drawStoreDecoration($shopData, $countryName, $logoPath, $letterhead)` draws the fold
marks, the page number and the footer - and, for an old override that asks for it (`$letterhead`
true, the default), the former canvas letterhead (logo top right and a rule); the stock templates pass
false, the letterhead is the shared HTML one. The footer, in the documents' DejaVu Sans: a dark rule
across the text width with "Page x of y" at its right end, then up to four columns - the store (its
name as the heading, the address), Contact (phone, fax, e-mail, website), Company (owner, VAT number,
commercial register, legal venue) and Bank details (bank, IBAN, BIC; account number and bank code
only without IBAN/BIC), the headings small capitals like the blocks' labels (`PDF_FOOTER_*`). Empty
values are left out, empty columns too, the rest share the width, and a value too long for its
column is shortened with an ellipsis. An override can call it and draw more on top. It is **PHP drawing code**: dompdf calls it once per page after
the layout is done, with `$this` the view and `$this->pdfPage` a `ConfigboxPdfPage`:

| `$this->pdfPage->…` | |
|---|---|
| `canvas` | the dompdf canvas: `line()`, `filled_rectangle()`, `text()`, `image()`, `get_width()`, `get_height()` |
| `fontMetrics` | `getFont()`, `getTextWidth()` |
| `number`, `count` | this page's number (from 1) and the page count |

Values are drawn with `text()` as they are - not HTML-escaped (the PDF would show `&amp;`) and never
written into code. Whatever the template prints is discarded. Outside the callback `pdfPage` is NULL
and the template returns at once, so an old `default.php` override that still calls
`$this->renderView('header_footer')` draws nothing and breaks nothing.

The decoration is drawn on top of the page content, so the page's bottom margin must clear the
footer (the rule sits 78 pt above the page's edge, the page number 13 pt above the rule): the shared
36 mm of `pdfdocument/tmpl/styles.php`.

---

## 3. Output values in HTML

`ConfigboxQuestion`:

| | |
|---|---|
| `static outputIsHtml()` | FALSE by default. A type returning markup on purpose overrides it with TRUE and escapes the customer's part of that markup itself. No stock or shipped customization type does. Static, because an order line knows only the type name of the question it froze. |
| `static getOutputValueHtml($questionType, $outputValue)` | the value escaped - or as it is when the type declares HTML |

Where it is applied - always in the view, on copies, so a template override that prints the value is
safe and the cached order and cart data stay plain text for the JSON answers:

| View | Value | Reaches |
|---|---|---|
| `position` | each order line's `output_value` (an upload becomes a download link with its name escaped) | the order record in the cart/checkout, the admin's order view, every mail with the order overview, the quotation, slip and invoice PDFs |
| `cart` | each cart selection's `outputValue` | the cart page |
| `blockpricing` | each question's `outputValue` in the pricing tree | the configurator's price overview |

The configurator's live update of that overview (`configurator.js`, `cbSelectionChange`) inserts the
value with `.text()`. The customer's comment on a quotation request is escaped in
`views/quotation/tmpl/default.php`.

The JSON answers (runtime API, MCP, `makeSelection`) carry `outputValue` as plain text, unescaped:
a client escapes for its own output.

Notification mails: the placeholders of a notification's text (`{billing_first_name}`, `{comment}`,
the store's and the order's fields) are escaped in the HTML body and left as they are in the
subject (`ObserverNotifications::processNotificationPlaceholders()`).

---

## 4. Tests

`tests/specs/api/text-answer-injection.spec.ts` (TXTINJ-01..03): a text answer carrying a dompdf PHP
block, a `<b>` and an `<img onerror>` - set through the runtime API, through a quotation request
comment, and by an assistant over MCP - shows escaped on the cart page, the configurator page, the
admin's order view, the quotation mail and the Commerce 2 quote document, is printed as text in the
quotation PDF and the slip, and creates no canary file. `tests/specs/backend/order-pdfs.spec.ts` and
`tests/specs/api/materials-orders.spec.ts` render the slips, an invoice and the production sheet.
`tests/specs/backend/invoice-pdf.spec.ts` (INV-PDF-01..07) pins the invoice: A4, tax per rate with its net,
B2B and B2C, the exemption note, issue and due date, the page break before the totals and the payment
sentence. `tests/specs/frontend/commerce2-tax-per-rate.spec.ts` (TAXRATE-01..04) pins the tax per rate and the
issue date of the Commerce 2 quote and order documents.
