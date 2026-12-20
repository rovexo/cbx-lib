---
sidebar_label: "Quote, order and company screens"
description: "Change the back office's quote, order and company screens from your customization folder: the template parts and what each needs on $this, the onConfigboxGetDocumentFacts event that adds a line to a box, your own fields in forms, lists and filters, and the stable classes and data attributes."
---

# Customization — The back office's quote, order and company screens

How to change what your staff see on **Commerce › Quotes, Orders and Companies** and on the classic
checkout's **Orders**, without copying a whole screen. Read
[views & templates](com_configbox_overriding_views_and_templates.md) first for how an override is found.

Start with the smallest of these:

| You want to … | Use |
|---|---|
| Show one more line in a box (an ERP number beside the customer) | [the event `onConfigboxGetDocumentFacts`](#1-a-line-more-in-a-box) |
| Store a field of your own with a quote, an order or a company, show it in the list, filter by it | [a property](#2-fields-of-your-own) |
| Change the HTML of one section | [a template part](#3-template-parts) |
| Change colours, spacing, borders | [`custom.css`](#4-classes-tokens-and-scripts) |
| Change a label or a hint | [a language override](com_configbox_language_overrides.md) |

---

## 1. A line more in a box

Every box of facts on these screens is open to observers. The event runs when the box is drawn:

```php
onConfigboxGetDocumentFacts(&$facts, $document, $box, $record)
```

| Argument | What it is |
|---|---|
| `&$facts` | The rows, by reference. Each is an array with `label` and `text` (plain text, escaped when printed; line breaks are kept) and optionally `class` (on the value) and `url` (makes the value a link). Add, change, reorder or remove rows. |
| `$document` | `quote`, `salesorder` (a Commerce order) or `order` (a classic order) |
| `$box` | see below |
| `$record` | The quote's or the Commerce order's row (`cbx_order`); for a classic order the order record (`ConfigboxModelOrderrecord::getOrderRecord()`) |

| `$document` | `$box` |
|---|---|
| `quote` | `customer`, `partner` (only on a sales partner's quote), `dates`, `deal` (only with a deal) |
| `salesorder` | `customer`, `billing`, `shipping` (`billing` alone when both addresses are the same), `partner` (only on a sales partner's order), `dates`, `payment`, `agent` (only on an order an AI agent placed) |
| `order` | `billing`, `shipping` (only with a separate delivery address), `other`, `custom` (appears as soon as it has a row) |

```php
// data/customization/custom_observers/ErpNumbers.php   (registered as in the events guide)
class ObserverErpNumbers {

    function onConfigboxGetDocumentFacts(&$facts, $document, $box, $record) {
        if ($document !== 'quote' || $box !== 'customer') {
            return;
        }
        $number = MyErpHelper::getCustomerNumber($record->customer_party_id);
        if ($number) {
            $facts[] = array('label' => 'ERP number', 'text' => $number);
        }
    }

}
```

An observer that throws is logged and the box appears as CBX made it.

**The payment's note.** What the order page (and the customer's order page) says under an unpaid payment comes
from the payment method; change or add to it with

```php
onCbxPaymentNote(&$note, $providerKey, $order)
```

`&$note` is plain text (empty for none), `$providerKey` the method's key (`invoice`, `stripe`, …), `$order` the
`cbx_order` row.

## 2. Fields of your own

The quote, the Commerce order and the company are Kenedo models, so a field is added like on any stock
model: see [extending stock models](com_configbox_extending_stock_models.md).

| Screen | File | Function |
|---|---|---|
| Quotes | `model_property_customization/quote.php` | `customPropertyDefinitionsQuote()` |
| Commerce orders | `model_property_customization/salesorder.php` | `customPropertyDefinitionsSalesorder()` |
| Companies | `model_property_customization/company.php` | `customPropertyDefinitionsCompany()` |

The field is then in the form below the cards, in the list with `positionList`, and in the entity API. With
`addSearchBox` or `addDropdownFilter` it can be filtered by: on Quotes in a filter row of its own below the
**Filter quotes** panel, on the other lists among their filters. `listHideBelow` (`sm`, `md`, `lg`, `xl`) leaves a
column out on narrow screens.

The classic order is frozen at checkout and has no form. It keeps four values for customizations,
`custom_1` to `custom_4`, shown in the **Custom Order Values** card.

## 3. Template parts

Each part is loaded with `renderView()`, so `data/customization/templates/<view>/<part>.php` replaces that
section alone and the rest stays CBX's, updates included. Copy the core part, change it, keep the classes the
scripts work on (section 4). In a part `$this` is the view; what it uses is named in the comment at its top.

### A quote: view `quote`

| Part | Section | Uses on `$this` |
|---|---|---|
| `head` | Number, badges, the link to the order it became, PDF buttons, what it waits for | `quote`, `isPartnerQuote`, `agentEntries`, `approvalWaits`, `orderNumber`, `urlOrder`, `urlPdf`, `urlPdfCustomer` |
| `facts` | The boxes customer, partner (commission as frozen with the quote), dates (with **Raised by** where someone else than the customer and the partner raised it), deal | `quote`, `row`, `isPartnerQuote`, `customerFacts`, `partnerFacts`, `dateFacts`, `dealFacts`, `dealStatus` |
| `notes` | Reference, messages | `quote`, `storeMessage`, `storeMessageLabel` |
| `prices` | The lines, unit prices, discount, the release or save button. Not shared with the order's `lines`: this part carries the price form and its script hooks; the selections are the same in both (`getLineSelectionsHtml()`) | `quote`, `row`, `lineRows`, `selectionsByLine`, `awaitsRelease`, `showsPriceForm`, `hasPriceFields`, `maySetPrices`, `belowListSentences`, `suggestedValidUntil`, `urlRelease`, `urlSetPrices` |
| `answer` | Return or decline without prices | `quote`, `urlDecline` |
| `totals` | Earnings and totals | `quote`, `awaitsRelease`, `releaseLocked`, `partnerEarnings` |
| `internalnote` | The store's own note | `quote`, `detail`, `urlInternalNote` |
| `revisions` | Earlier versions | `detail['revisions']` |

### The quotes list: view `quotes`

| Part | Section | Uses on `$this` |
|---|---|---|
| `settings` | The line with pricing and validity | `quotePricingModeLabel`, `quoteValidityDays`, `waitingCount`, `mayOpenSettings`, `urlSettings` |
| `filters` | The **Filter quotes** panel | `quoteFilters`, `filterChoices`, `activeFilterCount`, `urlList`, `urlReset` |

### A Commerce order: view `salesorder`

The page shows the order from its frozen rows: who placed it and for whom, the addresses as they were at the
checkout, the lines with their selections and prices, the payment and the totals. The record's form follows below.

| Part | Section | Uses on `$this` |
|---|---|---|
| `head` | Number, status and payment badges, where it came from, the link to its quote, the PDF buttons | `order`, `orderRow`, `isProvisional`, `originKey`, `originLabel`, `quoteNumber`, `urlQuote`, `paymentState`, `paymentStateLabel`, `urlPdf`, `urlPdfCustomer` |
| `facts` | The boxes customer, addresses, sales partner, dates | `order`, `orderRow`, `customerFacts`, `billingLines`, `shippingLines`, `partnerFacts`, `dateFacts` |
| `payment` | Way of payment, state, transaction number, the method's note, the attempts | `orderRow`, `paymentState`, `paymentStateLabel`, `paymentFacts`, `paymentNote`, `paymentAttempts`, method `getAttemptStatusLabel()` |
| `notes` | Customer reference, cost centre, the buyer's note | `order` |
| `lines` | The lines with SKU, quantity and prices, and each line's selections as the customer's pages show them | `order`, `lineRows`, `selectionsByLine`, method `getLineSelectionsHtml()` |
| `agent` | Which AI agent placed it | `record`, `orderRow`, `agentFacts`, `agentEntries` |
| `amounts` | Partner earnings and totals | `orderRow`, `totals`, `earnings`, `partnerName` |

`order` is the order as the customer's own order page gets it (`ConfigboxStorefrontCommerceHelper::projectOrder()`:
`lines`, `customer`, `placedBy`, `approvedBy`, `billingAddress`, `shippingAddress`, `customerReference`,
`costCenter`, `note`, `totals`); `orderRow` the `cbx_order` row; `lineRows` the `cbx_order_line` rows by id.
`originKey` is one of `punchout`, `import`, `host`, `agent`, `quote`, `partner`, `staff`, `checkout`;
`paymentState` one of `paid`, `open`, `pending`, `failed`, `refunded`.

The way of payment comes from what was recorded when the order was placed: **on account** (`cbx_order.ordered_on_account`,
from update 3.8.366 on), the payment method's name, or **marked paid by hand**. Orders placed before 3.8.366 without a
payment method say **Not recorded** - the page does not guess from today's settings.

**Online payments that have not gone through** (numbers starting `P-`) are no orders: the list, exports and the API leave
them out. The orders list says how many there are and links to a page of their own (`salesorders`, `show=awaitingpayment`,
part `salesorders/awaitingpayment`, uses `provisionalOrders`; the days come from `ConfigboxCommerce2Provisional::getRetentionDays()`). Opened, such an order shows
the parts above read-only: no form, no PDF, no materials.

The **PDF** buttons open the order confirmation (`salesorders.downloadPdf`, `copy=store`; on a sales partner's order
also `copy=customer`, at the customer's prices). The PDF is the one the customer gets with the order (`Commerce2QuoteDocument::getOrderView()`); the classic manufacturing slip (`adminorder/slip`) is not drawn for Commerce orders: it reads the classic order's
tables. Its content - lines, selections, quantities, delivery address - is all on this page and in the PDF.

Its Materials section is the classic order's part `adminorder/materials`, with four of that part's variables filled:
`materials`, `materialsOrderId`, `materialsReadOnly` and `materialsShowCosts`. The others are `null` here, so use them only
where `materialsReadOnly` is false.

### A classic order: view `adminorder`

| Part | Section | Uses on `$this` |
|---|---|---|
| `status` | Status and its button | `orderRecord`, `statusSelect`, `component`, `controllerName` |
| `slip` | Manufacturing slip | `orderRecord` |
| `invoice` | Invoice | `orderRecord`, `invoiceData`, `invoiceGenerationMode`, `invoicePrefix`, `nextInvoiceSerial` |
| `materials` | Materials, **on both order screens** | `materials`, `materialsOrderId`, `materialsReadOnly` (true on a Commerce order), `materialsShowCosts`; on a classic order also `materialsParts`, `materialsPartsSearchUrl`, `materialsPushes`, `materialsPushSources` |
| `address` | Billing, delivery, other info | `orderRecord`, `billingFacts`, `shippingFacts`, `otherFacts`, `showPlatformUserEditLink`, `urlPlatformUserEditForm` |

The products table is the view `record`. What a payment service shows about a payment is the file
`order_details.php` in its [connector](com_configbox_payment_connectors.md).

### The classic orders list: view `adminorders`

| Part | Section | Uses on `$this` |
|---|---|---|
| `kinds` | The quick row Everything, Quotations, Saved carts, Orders | `kindLinks` |
| `filters` | The filter fields | `filters`, `statusDropdown`, `hasActiveFilter` |
| `table` | The table | `orders`, `listingData`, `component`, `controllerName` |

### Companies: views `company` and `companies`

| Part | Section | Uses on `$this` |
|---|---|---|
| `company/summary` | The card above the form. Drawn again after everything done in it. | `partner`, `people`, `counts`, `listLinks`, `rates`, `earnings`, `currency`, `statusLabels`, `signInSecurity`, `mayResetSignIn`, `welcomeDraft`, `urlManagerRecord` |
| `company/changerequest` | A change request that waits | `record`, `changeRequest`, `changeCurrent`, `changeCurrentForm`, `changePrefilled`, `changeLocked`, `changeRequesterName`, `urlDeclineChange`, `urlChangeShowCurrent`, `urlChangeFill` |
| `companies/companyrequest` | Account requests: a company asks for an account | `request`, `requestType`, `requestSuggestedCompanyId`, `companyRequestFields`, `customerGroups`, `existingDirectCompanies`, `urlDecide`, methods `getCardValue()`, `getCardInvalidClass()`, `getCardAriaInvalid()`, `getCardIssueNote()` |
| `companies/agentrequest` | Account requests: an AI agent asks for access | `request`, `requestType`, `isRestricted`, `urlDecideAgent`, method `getCardValue()` |
| `companies/machinerequest` | Account requests: a system asks for access | `request`, `requestType` |
| `companies/changerequest` | Account requests: a company's details are to change | `request`, `requestType`, `urlDeclineChange`, method `getCardValue()` |

In the four cards, `request` is the request the card is about. The methods put back what was typed, and mark the fields in
question, when a decision could not be saved.

### Example

A note above the materials. The part serves classic and Commerce orders; the condition shows this note on classic orders only,
leave it out to show the note on both:

```php
<?php
// data/customization/templates/adminorder/materials.php - start from a copy of the core part
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewAdminorder */
?>
<section class="card mb-3 cb-doc-card cb-order-materials">
	<div class="card-body">
		<h2 class="cb-doc-heading"><?php echo KText::_('Materials');?></h2>
		<?php if (!$this->materialsReadOnly) { ?>
			<p class="text-body-secondary"><?php echo KText::_('MY_MATERIALS_HINT', 'Cut lists go to hall 2.');?></p>
		<?php } ?>
		<?php // ... the rest of the core part ... ?>
	</div>
</section>
```

## 4. Classes, tokens and scripts

**Building blocks** for your own sections: `cb-doc-card`, `cb-doc-heading`, `cb-doc-boxes` with `cb-doc-box`,
`cb-doc-section`, `cb-doc-actions`, `cb-doc-hint`, `cb-facts` (a label and value list), `cb-amounts`, and
`cb-fold` with `cb-fold-summary` and `cb-fold-chevron` on a `<details>`. In PHP:
`ConfigboxCommerceHelper::getFactListHtml()`, `getDocumentFactsHtml()` (with the event), `getAmountRowsHtml()`,
`KenedoViewHelper::getBadgeHtml()` and `getEmptyListHtml()`. They use Bootstrap's variables and the `--cb-*`
tokens, so they follow the light and dark scheme.

**Root classes:** `cb-quote-summary` (with `cb-quote-awaits-release`), `cb-order-summary` (with `cb-order-provisional`,
`data-origin` and `data-payment-state`), `view-adminorder`, `view-adminorders`, `cb-quote-filters`, `cb-company-summary`.

**On the Commerce order page:** `cb-order-number`, `cb-order-origin`, `cb-order-payment-badge`, `cb-order-quote-link`,
`cb-order-pdf`, `cb-order-pdf-customer`, `cb-order-provisional-note`; the customer box's values `cb-order-customer-company`,
`-name`, `-email`, `-phone`, `-vat`; `cb-doc-address` with `cb-order-address-billing` / `-shipping`; `cb-order-payment` with
`cb-order-payment-method`, `-state`, `-transaction`, `-due`, `cb-order-payment-note`, `cb-order-payment-attempts` and rows
`cb-order-payment-attempt[data-status]`; `cb-order-words`; `cb-order-lines` with rows `cb-order-line[data-line-id]` and
`cb-order-line-title`, `-sku`, `-selections`, `-partner-price`, `-total`. A line's selections are the customer pages' (`ConfigboxSelectionList::renderLineDetails()`, view `selectionlist`, parts `line`, `line_summary`, `line_details`) - override them there and both sides change; the back office passes its own heading
("Selections", text key `BACKOFFICE_LINE_SELECTIONS`, the option `heading` of `renderLineDetails()`, `$this->heading` in the
part `line`). An e-mail address in a box breaks only before its `@` and dots (`ConfigboxCommerceHelper::getBreakableTextHtml()`,
`cb-email`). Address lines name the state and the country; a subdivision code the store's states do not know (`FR-33`) is left
out (`ConfigboxCountryHelper::getRegionLine()`). The record form's fields are folded under "Edit the order", its title and buttons in view (part
`editform` sets `KenedoView::$fieldsFoldLabel`; `cb-form-fields-toggle`, `cb-form-fields-panel`; text key `ORDER_EDIT_FOLD`);
a store that wants them open overrides that part. Any Kenedo record form folds the same way when its view sets
`fieldsFoldLabel`. The fields open by themselves when a field in it is invalid or a save was refused (`configbox/disclosure` listens
for the `invalid` event and for `cbx:form-errors`, which kenedo dispatches on a form whose save was refused). On the quote:
`cb-quote-order-link`, `cb-quote-raised-by`. The page has no script of its own.

**The reviews list** shows the rating as `cb-review-rating` (`data-rating`, stars, the number as its label), the start of
the text as `cb-review-excerpt`, and opens on the reviews waiting for approval when some wait. Both cells come from the
model's properties (`listValue`), so a property customization of `reviews` can replace them.

**What the scripts need.** An override that leaves one of these out loses that function:

| Module | Classes and attributes |
|---|---|
| `configbox/quotelineprices` | an `input` with `data-list-price`, and the button `cb-quote-reset-list` inside the same parent element (`cb-quote-unit-price` is for styles only) |
| `configbox/quoteRecord` | every form inside `cb-quote-summary`: its `type="submit"` buttons, each with a `spinner-border d-none`; `cb-quote-decline-message` must not be empty |
| `configbox/quotesList` | `cb-quote-filter-form`, `cb-quote-filter-apply` |
| `configbox/adminOrders` | `cb-order-status-form`, `cb-order-messages`, `cb-order-release-invoice` with `data-order-id` and `data-url`, `cb-order-invoice-form` |
| Kenedo's list script | `cb-list-filter`, `cb-list-filter-btn`, `trigger-reset-list-filters`, `trigger-order-list`, `cb-item-checkbox`, `cb-list-data` |
| `configbox/companyRecord` | the `data-` attributes of `cb-company-summary` and the classes in `company/summary` |

Forms post to core tasks: keep `ConfigboxFormTokenHelper::getHiddenField()` and the field names.

## 5. What cannot be changed this way

- **The filters of the Quotes panel** are a fixed set, checked by `ConfigboxQuotePricing::cleanFilters()`. A
  filter of your own comes with a field of your own (section 2).
- **The kinds of account requests** come from `ConfigboxCommerce2CustomerArea::getRequestTypeRegistry()`; the
  cards can be overridden, a kind cannot be added from the customization folder.
- **The columns of the classic orders list** are in its `table` part, not in properties: the old checkout's
  records are not a Kenedo model. Override the part.
- **What a button does** (releasing prices, declining, setting a status) is core's: the rules about who may
  do it are in the tasks, not in the templates. React to it with
  [events](com_configbox_events_and_observers.md) (`onConfigboxCommerceQuotePricesSaved`, `…PricesReleased`,
  `…Returned`, `…Declined`, `…Accepted`) or [webhooks](../technical/com_configbox_webhooks.md).
- **Where an order came from and its payment state** are a fixed set of keys (section 3): a new origin or state
  needs core. Their labels are texts and can be changed with a language override; the boxes take more rows by the event.
- **The way of payment of an old order** cannot be told after the fact: orders placed before update 3.8.366 without a
  payment method say **Not recorded**.
- **A whole view class** can only be replaced, see
  [system overrides](com_configbox_system_overrides_and_boot_hooks.md).
