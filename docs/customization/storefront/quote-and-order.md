---
description: "The Commerce quote and order pages for designers: every quote state (price requested, priced, partner, over the limit, approval, expired, returned, declined), the partner's earnings and deal, accepting, the order page and its thank-you header, all status badges, messages, phone layout and settings."
---

# Quote and order pages

A **quote** shows what was asked for, its prices once they are there, and the way to accept it. An
**order** shows what was ordered, its status and payment; right after ordering it is also the
thank-you page. Both open in the customer area or the partner area. US-4.9, US-5.4, US-6.2, US-6.4,
US-6a.4 to US-6a.8.

| | |
|---|---|
| **Views** | `commerce2quote` (with the dialog `customerdialog`), `commerce2order` |
| **Reached from** | The Quotes and Orders tabs of the [customer area](customer-area.md#quotes) and the [partner area](partner-area.md#quotes), [Checkout & quotes](checkout-and-quotes.md#checkout--quotes) (a quote), the [Commerce checkout](checkout-and-quotes.md#the-commerce-checkout) and the [payment page](checkout-and-quotes.md#the-payment-page) (the order), **Add to a quote** in the [configurator](configurator.md#the-finish-buttons), the [approvals page](more-commerce-pages.md#approvals), e-mails: see [how it connects](#how-it-connects) |
| **Leads to** | [The order](#the-order) (**Show the order**), the [cart](cart.md) (**Amend**, **Copy into a new quote**, **Continue shopping**), back to the [customer area](customer-area.md#quotes), the [partner area](partner-area.md#quotes) or the [approvals page](more-commerce-pages.md#approvals), the PDF in a new tab |
| **Exists when** | Commerce is on |
| **Look** | Storefront design. Quote page: `storefront.css` and `commerce2-quote.css`. Order page: `storefront.css` and `commerce2-checkout.css`. Light and dark. |
| **Templates** | `views/commerce2quote/tmpl/default.php` (quote page), `customerdialog.php` (the customer "Edit" dialog, a part of the same view loaded with `renderView()`, not a view); `views/commerce2order/tmpl/default.php` (order page) with its part `payment` (how an unpaid order is paid); view classes `src/Sales/Views/Commerce2QuoteView.php`, `src/Sales/Views/Commerce2OrderView.php` |
| **Root element** | Quote: `div.cb-content.kenedo-view.view-commerce2quote.commerce2-quote-detail-view`; the parts swapped after a field save or **Apply** are marked `[data-quote-part]` (e.g. `.commerce2-quote-status-panel.status-<status>`); Order: `div.cb-content.kenedo-view.view-commerce2order.commerce2-order-detail-view` > `.commerce2-order-meta-bar`, `.commerce2-lines-card`, `.commerce2-card` |
| **Styles** | Quote: `assets/css/storefront.css`, `assets/css/commerce2-quote.css`, `tom-select.bootstrap5.css`; Order: `assets/css/storefront.css`, `assets/css/commerce2-checkout.css` |
| **Scripts** | Quote: once `configbox/commerce2quotepage::initQuotePage`, `configbox/commerce2quotecustomer::initCustomerDialog` (when the customer may be edited); each `configbox/formissues::initEach`. Order: none of its own. On both pages each line's selections are a nested view (`selectionlist`, template `line`) that brings `configbox/disclosure::initOnce` for **Your selections** |
| **Requests** | Show: `controller=commerce2quotes&task=showQuote&quote_id=<id>`, `controller=commerce2order&task=showOrder&order_id=<id>` (`placed=1` after Place order); inside the partner or customer area the same pages under `.../quotes/<id>`, `.../orders/<id>`. Quote forms post to `commerce2quotes` tasks (below); PDFs `task=downloadPdf` |
| **Data** | Quote: `$this->quote`, `$this->lines` and `$this->configsByLine`, the frozen rows of the quote (shaped as the `quote`, `quote-line` and `quote-line-config` records), plus prepared arrays for the approval, the partner's earnings and the deal. Order: `$this->order` and its lines, the same for the `sales-order` records. See [Data](#data) |
| **Texts** | `COMMERCE2_STORE_*`, `COMMERCE2_QUOTE_*`, `COMMERCE2_PARTNER_*`, `COMMERCE2_APPROVAL_*`, `COMMERCE2_PDF_*` in `language/<tag>/frontend.ini`; override in `language_overrides/<tag>/overrides.ini` |

## Questions for this screen

Ask these after the [nine questions](../com_configbox_storefront_design.md#1-questions-to-ask-before-designing-a-screen)
about the store. If nobody answers, use the defaults in brackets.

1. A **quote** or an **order**, and in which status? *(a priced quote that can be accepted)*
2. Who reads it: the customer, a person of the customer's company, or the **sales partner** who made it?
   *(the customer)*
3. Is the quote priced yet, or still waiting for the store's prices? *(priced)*
4. May the reader **accept** it, and does that need an approval in their company? *(yes, no approval)*
5. May the sales partner **change prices** for the customer? *(no)*
6. How many lines, and how many answers per line in the summary before "and 5 more selections"? *(two lines)*
7. Is there a date until which the quote is valid? *(yes)*

The wording of this screen, text by text: [Default texts](texts/quote-and-order.md).

## What it looks like

Pictures taken in a demo store, in light and dark (the docs show the one that matches your reading theme). They show one variant each; the text below covers the others. Pictures of the quote page follow.

![The order page right after ordering: "Thank you, we have received your order", the facts bar (order number, date, ordered by, Status "Pending", Payment "Awaiting payment"), the two address cards, the lines with configuration code and "Show all 11 selections", the totals, and Continue shopping, Download as PDF, To your orders.](img/order-page-1440.webp)

*The order page right after ordering · wide screen, 1440 px*

## The quote

Top to bottom:

1. **Toolbar**: Back, "Show the order", **Download as PDF** (partners: "PDF for me" and "PDF for
   customer"), **Amend** (returned quotes), **Copy into a new quote** (the primary button once
   expired).
2. **Title** "Quote %s", and once a notice after an action.
3. **Status panel**: the status badge, "Valid until" or "Expired on %s", the deal badge and "Show
   order %s"; Created by, what an AI agent did, your reference, cost centre; "This quote is
   non-binding."
4. **Deal** (partners only): stages, a close date, Won, Lost with a reason, Reopen.
5. **Facts**: badges "Sales partner quote" and "Revision %s"; the customer (with **Edit** while the
   quote is open), the sales partner with its regional sales manager, the dates.
6. "Message from %s", your note with the request, earlier revisions (folded).
7. The addresses, **the lines** (with "Configuration code" per line where printed), the totals.
8. **Partner earnings**, once prices are released: our unit price, your unit price, commission,
   your overage, "You earn on this quote", "Your customer pays, net", **Discard changes**,
   **Apply**.
9. Approval panels (store, company).
10. **Accept**: "Your order reference (optional)", "Cost centre (optional)" and **Accept and check out**
    (**Continue to checkout** once a checkout of it was started) with the days left under it ("3 days left",
    "Last day today"), or a sentence in its place that says why not.

| Variant | When | What changes |
|---|---|---|
| `quote-price-requested` | Manual pricing, prices not released yet | No prices; "We have received your request and are preparing the prices…" |
| `quote-priced` | Prices released or automatic | Prices, validity date, **Accept and check out** |
| `quote-checkout-started` | A checkout of the quote was left (cancelled payment, closed tab) | **Continue to checkout**; the quote is still open |
| `quote-partner-for-customer` | A partner raised it for its customer | Accept reads "Customer accepted - check out"; the earnings panel |
| `quote-partner-prices-editable` | Also **Sales partners may change prices for their customers** (store, group or company), and the quote is a draft or sent | The partner's line price fields; the customer pays at least the list price |
| `quote-over-limit` | The total is above the buyer's limit | **Ask for approval** and "Your order will wait…"; then "This order waits for an approval" / "%s wants to order this. It is above the limit of %s net, so somebody has to approve it first." |
| `quote-approval` | A company approver may decide | **Approve and order** or **Decline**, "A note for your colleague (optional)". Where the person who asked pays first the button reads **Approve** (`$this->approveLabel`): the approval makes no order, the quote is approved and they get **Continue to checkout** and an e-mail with its link |
| `quote-approved` | Approved, not ordered yet (its buyer pays first) | "This order is approved" / "%s approved it. It is ordered once it is checked out and paid." and the approver's note; **Continue to checkout**. A change of its prices or tax before it is ordered withdraws the approval (`Commerce2QuoteService::withdrawApproval()`) |
| `quote-agent-waiting` | An AI agent's order waits for the store | "This order was placed by an AI agent and waits for our approval. We will write to you as soon as it is decided." |
| `quote-expired` | Past its validity date | "This quote expired on %s and can no longer be accepted. Copy it into a new quote - its prices are then worked out again."; only Copy |
| `quote-returned` / `quote-declined` | The store returned or declined it | The reason; **Amend** for a returned quote ("The store sent this quote back for changes. Amend it and ask for prices again.") |
| `quote-no-checkout` | The group has **Enable checkout** off | "To order, please contact us." instead of Accept |

The dialog "Customer of this quote" names or changes the customer: **The quote is for** offers the
partner's customers, "A new customer" or (where allowed) "Without naming a customer"; then
**Customer type** (Company or Personal account), Name, Email, Phone and VAT ID, and a hint that a
change applies to this customer everywhere and may recalculate the VAT. **Cancel** and **Save**.

**Below 576px** the toolbar stacks, the lines become one block per line, the accept form stacks and
the dialog loses its frame and rounded corners. **Below 560px** the addresses go to one column.

### Interactions

What each control on the quote does. The quote's forms are sent without a page load
(`configbox/commerce2quotepage`); only Amend and Copy post the plain way and leave the page.

| Control | What happens | Feedback | Afterwards | Phone |
|---|---|---|---|---|
| **Back** (left of the toolbar, and again under the page) | Loads the page the visitor came from | Normal link | The Quotes tab of the [partner area](partner-area.md#quotes) or the [customer area](customer-area.md#quotes). Opened from the approvals page it reads "Back to approvals" and leads to the [approvals page](more-commerce-pages.md#approvals) | Same |
| **Show the order**, "Show order %s →" in the status panel | Loads the order this quote became | Normal link | [The order](#the-order), without the thank-you head | Same |
| **Download as PDF**; partners **PDF for me** and **PDF for customer** | Opens the PDF in a new tab | Normal link | The quote stays open | The toolbar is one column below 576px |
| **Amend** (returned quotes) | Posts the page: the quote's lines go into a new cart that remembers the quote | A spinner shows on the button and the button is disabled | The [cart](cart.md), with "Quote %s is in your cart to be amended - %s of %s lines. Change what is needed, then ask for a quote: it is sent to us again under the same number."; lines that could not be copied follow "Not copied:". On failure the quote again, with "The quote could not be put into a cart. Please try again." | Same |
| **Copy into a new quote** | As Amend, without the link to this quote | As Amend | The [cart](cart.md), with "Quote %s is copied into your cart - %s of %s lines. Asking for a quote from it raises a new quote." | Same |
| **Edit** on the customer block | Opens the dialog "Customer of this quote", reset to the quote's customer: what was typed and not saved last time is gone | – | The focus goes to the first visible field, or to **The quote is for** | The dialog loses its frame below 576px |
| **The quote is for** | Choosing a customer fills Customer type, Name, Email, Phone and VAT ID with that customer's details; "A new customer" empties them; "Without naming a customer" hides them and leaves them out of what is sent | A list of more than ten customers is searchable (Tom Select) | Focus stays | Same |
| **Save** in the dialog | Checks the required fields, then sends the dialog | Missing fields are marked under each field and the first takes the focus; the button is busy while it waits | The dialog closes and the whole page is put in place, with the notice "The customer of the quote is saved." or "The customer of the quote is saved. The VAT and the totals are recalculated for this customer - the net prices are the same." scrolled into view | Same |
| **Cancel**, the close button | Closes the dialog; nothing is saved | – | The quote as it was | Same |
| **Your order reference (optional)**, **Cost centre (optional)** | Each is saved on its own when it is left changed; an unchanged field sends nothing | "Saving..." next to the field, then "Saved" for 4 seconds; a refused value is marked under the field; no connection: "That could not be saved. Please check your connection and try again." | The reference and cost centre in the status panel update in place; the focus stays where the visitor moved it | Fields keep 16px text on touch phones, so the page does not zoom |
| **Accept and check out** / **Continue to checkout** (partner for its customer: **Customer accepted - check out**) | Saves the reference and cost centre and opens [the checkout of the quote](checkout-and-quotes.md#the-commerce-checkout): the quote's prices, its addresses chosen; paying first the order exists once the payment went through, on account at once. Until then the quote stays open | The button is busy | The checkout opens. Refused (expired, no permission): the sentence under the form, the page stays | The button is full width below 576px |
| **Ask for approval** (over the limit) | As Accept; the order waits for an approver | The button is busy | The page in place with the notice "This order waits for an approval." and the limit it is above, and the panel "This order waits for an approval" | As Accept |
| **Approve and order**, **Decline**, with "A note for your colleague (optional)" (company approvers) | Decides the waiting order | The pressed button is busy | The page in place with "Approved - the order is placed.", "Declined. The quote stays as it is; nothing was ordered." or, for an order an AI agent placed, "Approved. An AI agent placed this order, so it now waits for our approval - we will write to you as soon as it is decided." | Same |
| A deal stage (partners) | Moves the deal to that stage | The stage button shows its spinner; the current stage, and every stage of a closed deal, is disabled | The page in place with "The deal is now at %s." | Two stages per row below 576px |
| **Save date**, or Enter in **Expected close** | Saves the expected close date | The button is busy | "The expected close date is saved." | Same |
| **Won** | Closes the deal as won | Busy | "The deal is marked as won."; the panel shows "Won on %s" and **Reopen** | Same |
| **Lost** | A disclosure opens "Why was it lost? You may leave this empty." and **Close as lost**; Enter in the reason closes it as lost | Busy on **Close as lost** | "The deal is marked as lost."; "Lost on %s" with the reason | Same |
| **Reopen** | Opens a closed deal again (not once the quote is an order) | Busy | "The deal is open again." | Same |
| **Your unit price** (partners, open quote) | Typing marks the field as changed; nothing is sent yet | "You changed prices that are not applied yet." appears; **Apply** and **Discard changes** are usable only now | Focus stays | The earnings table scrolls sideways below 576px |
| **Apply**, or Enter in a price | Checks every changed price, then sends them all at once; one wrong price stops all | A wrong price is marked ("%s is not a price.", "A price cannot be below zero.") and takes the focus; Apply is busy and Discard disabled while it waits | Commission, "Your overage", "You earn on this quote", "Your customer pays, net" and the price notes update in place; "Your prices were saved." next to the buttons for 4 seconds | Same |
| **Discard changes** | Puts the prices back to what is applied | The marks go | Focus stays | Same |
| **Earlier revisions (%s)** | A disclosure opens each earlier revision: its lines and the store's message | – | Stays open until closed | Same |
| **Your selections** on a line | Opens every question with its answer, by the product's pages, the answer's price where prices show; again closes it | The chevron turns; `aria-expanded` | Focus stays; the summary line above stays | 44px tall on touch screens; the question above its answer below 576px |
| **What the agent did for this** | Loads the visitor's agent activity, narrowed to this quote | Normal link | [Agent activity](customer-area.md#agent-activity) | Same |

While partner prices are changed and not applied, every other form the script sends refuses and
says "Please apply or discard your price changes first.", and the prices form scrolls into view;
leaving the page, also by Amend or Copy, makes the browser ask first. A refusal from the server is shown under the field it
names, or in the form's summary line above its fields; the focus does not move. A session that ended
answers "Please log in to continue." Without the script every form posts the plain way and the quote
reloads with the sentence as a message. The dialog closes with Esc, as any Bootstrap dialog.

## The order

Top to bottom:

1. Right after ordering: a check mark, "Thank you, we have received your order" and "A copy of these
   details is saved to your account." Later: the title and **Back**.
2. **Facts** (`cb-facts`): order number, number in the shop, order date, ordered by, approved by,
   cost centre, the AI agent where one ordered, and the **Status** and **Payment** badges.
3. **Where your order is** (the part `tracking`), once the order has a parcel: for each parcel the carrier, the tracking number,
   its state as a badge, the day it should arrive, its way in four steps, **All events** and **See it at ...** (the
   carrier's page). A parcel nobody asks a carrier about shows only its number, the day it was shipped and the link. See
   [Where people see them](../cbx_carriers_and_shipments.md#where-people-see-them).
4. Cards for the shipping and billing address; **Delivery** (the part `delivery`), where a delivery method was chosen: its
   name, carrier, note and price, or "plus shipping" while the store still tells the cost; and, while the order is unpaid, "Payment instructions"
   (the part `payment`): the bank transfer's account (IBAN in groups of four), or the method's sentence on how
   it is paid - the invoice says "We'll send an invoice with payment details after your order is confirmed."
   (`COMMERCE2_PAYMENT_INVOICE_PLACED`). A method a store adds says its own with `getPaymentNote($settings)`;
   the text of a core method changes through its key in overrides.ini, the look by overriding the part
   (`templates/commerce2order/payment.php`, with `$this->paymentInstructionsHtml` and `$this->paymentNote`).
5. **The lines**: Item, Qty, Net, Tax rate, Tax; the answers as one line and **Your selections**
   (every question and answer); shipping rows from the host; the total.
6. Right after ordering: **Continue shopping**, **Download as PDF**, **To your orders**. Later:
   only **Download as PDF**, as the main button (Back is at the top).

A partner's customer sees the partner's prices. "That order could not be found." when it is not the
visitor's. **Below 576px** the lines become blocks with labels and the buttons stack.

### Interactions

The order page has no forms: everything on it is a link, apart from the disclosures of the selections and the parcels' events.

| Control | What happens | Feedback | Afterwards | Phone |
|---|---|---|---|---|
| **Back** (top right) | Loads the page the visitor came from | Normal link | Inside the partner area where they came from, else the Orders tab of the [partner area](partner-area.md#orders) or the [customer area](customer-area.md#orders) | The buttons under the page stack below 576px |
| **Continue shopping** (right after ordering, the main button) | Loads the cart page | Normal link | The [cart](cart.md); in the partner area, the partner's [product list](product-list.md) where one is set | As Back |
| **Download as PDF** | Opens the order confirmation as a PDF in a new tab | Normal link | The order stays open; an order that is not the visitor's sends them to their Orders tab instead | As Back |
| **To your orders** (right after ordering) | Loads the list of orders | Normal link | The Orders tab of the [customer area](customer-area.md#orders) or the [partner area](partner-area.md#orders); never back to the checkout | As Back |
| **Your selections** on a line | Opens every question with its answer, as on the quote | The chevron turns; `aria-expanded` | Focus stays | The question above its answer below 576px |
| **All events** on a parcel | Opens what the carrier reported, newest first | The chevron turns; `aria-expanded` | Focus stays | Same |
| **See it at ...** on a parcel | Opens the carrier's page of the parcel in a new tab | Normal link | The order stays open | Same |
| **What the agent did for this** (fact "Agent") | Loads the visitor's agent activity, narrowed to this order | Normal link | [Agent activity](customer-area.md#agent-activity) | Same |

The thank-you head shows only when the page is opened with `placed=1`, which the Commerce checkout and
the payment page add; a reload keeps it, a visit from a list or from the quote never shows it. Signed
out, or with Commerce off, the order address leads to the [cart](cart.md).

## How it connects

| Direction | Screen | When |
|---|---|---|
| From | [Checkout & quotes](checkout-and-quotes.md#checkout--quotes), **Request a quote** / **Create quote for customer** | A quote is raised: the quote, with "Your quote has been created." |
| From | [Checkout & quotes](checkout-and-quotes.md#checkout--quotes), an order above the buyer's limit | The order becomes a quote that waits for approval: the quote |
| From | [Commerce checkout](checkout-and-quotes.md#the-commerce-checkout) | An order above the buyer's limit becomes a quote that waits for approval: the quote. Otherwise the order with the thank-you head, or without it when the payment could not start |
| From | [The payment page](checkout-and-quotes.md#the-payment-page) | Payment done: the order with the thank-you head |
| From | [Configurator](configurator.md#the-finish-buttons), **Add to a quote** | A partner person puts the configuration in a quote: the quote, with a notice saying so |
| From | [Customer area](customer-area.md#quotes), Quotes and Orders tabs; the [Company](customer-area.md#company) page's orders waiting for approval | Any customer: the quote or the order |
| From | [Partner area](partner-area.md#quotes), Quotes and Orders tabs | A partner person: the quote (with earnings and deal) or the order |
| From | [Approvals page](more-commerce-pages.md#approvals), **Look at it in full** | An order above a company limit: the quote, with "Back to approvals" |
| From | E-mails | Prices released, returned or declined, an approval asked for, an AI agent's order: the quote |
| To | [The order](#the-order) | **Show the order**, "Show order %s", once the quote is accepted |
| To | [Cart](cart.md) | **Amend** (returned quotes), **Copy into a new quote**; **Continue shopping** on the order |
| To | [Customer area](customer-area.md#quotes) or [partner area](partner-area.md#quotes) | **Back**, **To your orders** |
| To | [Approvals page](more-commerce-pages.md#approvals) | "Back to approvals", when the quote was opened from there |
| To | [Agent activity](customer-area.md#agent-activity) | **What the agent did for this**, when the visitor's own AI agent worked on it |
| To | The PDF, in a new tab | **Download as PDF**, **PDF for me**, **PDF for customer** |

<!-- FLOWS: generated by docs/internal/tools/storefront_flows.py -->
**In these flows:** [From product to order, by Commerce mode](flows.md#from-product-to-order-by-commerce-mode) · [Prices: shown, on request or hidden](flows.md#prices-shown-on-request-or-hidden) · [Finishing a configuration: which buttons, for whom](flows.md#finishing-a-configuration-which-buttons-for-whom) · [Leaving the cart](flows.md#leaving-the-cart) · [Requesting a quote and turning it into an order](flows.md#requesting-a-quote-and-turning-it-into-an-order) · [Quoting and ordering for a partner's customer](flows.md#quoting-and-ordering-for-a-partners-customer) · [Buying as a team, with limits and approval](flows.md#buying-as-a-team-with-limits-and-approval) · [Purchasing systems and AI assistants](flows.md#purchasing-systems-and-ai-assistants) · [Accounts: classic and Commerce](flows.md#accounts-classic-and-commerce)
<!-- /FLOWS -->

## Status badges

| Kind | Labels |
|---|---|
| Quote | Price requested, Draft, Awaiting acceptance, Accepted, Declined, Returned for changes, Expired, Converted |
| Order | Pending, Confirmed, Partly shipped, Shipped, Completed, Cancelled |
| Parcel | No status yet, Announced, On its way, Out for delivery, Ready for pick-up, Delivered, Needs attention, Returned |
| Payment | Paid, Awaiting payment |
| Deal (partners) | Open, Won, Lost |
| In lists | "Waits for approval" |

A status is always a badge with words in it; colour only supports it. On the order page Pending is a
plain badge, Confirmed, Partly shipped and Shipped strong, Completed and Cancelled quiet.

## Data

What the templates have to show, where it comes from, and its shape. Each page's templates read from
`$this`, the view object; `src/Sales/Views/Commerce2QuoteView.php` (`ConfigboxViewCommerce2Quote`) and
`src/Sales/Views/Commerce2OrderView.php` (`ConfigboxViewCommerce2Order`) declare each property with a doc
comment, so those files are the list of what a template can use. Neither page recomputes anything: both
show the rows frozen when the quote or order was made.

### Data: the quote

| On `$this` | What it holds | Comes from | Shape |
|---|---|---|---|
| `quote` | The quote: number, status, pricing mode, totals, currency, reference and cost centre, validity, approval and deal columns, the order it became | `ConfigboxModelQuote::getQuoteForParty()`, which also checks that the visitor may see it | The row of `#__cbx_quote`: the fields of the `quote` record (`generated/records/read/quote.php`), plus engine columns the model has no property for (`billing_address_snapshot`, `shipping_address_snapshot`, `revision`, `store_message`) |
| `lines`, `configsByLine` | The lines with product, quantity and prices; per line (keyed by its id) what was chosen | `ConfigboxModelQuote::getQuoteLines()`, `getQuoteLineConfigs()` | Rows of `#__cbx_quote_line` and `#__cbx_quote_line_config`: the `quote-line` and `quote-line-config` records |
| `taxesByRate` | The tax per frozen rate | `Commerce2QuoteService::getTaxesByRate()` | Arrays `{name, rate, taxable, amount}`, decimal strings |
| `billingSnapshot`, `shippingSnapshot` | The addresses as they were when the quote was made | The quote's JSON columns, decoded by the view class | Arrays, or `null` |
| `customerParty`, `forCustomer` | Who the quote is for (the customer block), and that customer again when somebody raised it for them | `Commerce2QuoteService::projectParty()` | Arrays: `id`, `name`, and the company for a person of a sales partner |
| `partnerInfo` | The sales partner that raised it, as this reader may see it | `ConfigboxCommerce2Partner::getPartner()`, picked by the view class | Array: `name`, `code`, `contact`, `email`, `phone`, `manager` |
| `approval`, `mandateExcess` | The company approval the quote waits for or went through; what is above the buyer's limit | `ConfigboxCommerce2Mandate::projectApproval()`, `ConfigboxCommerce2Mandate::getExcess()` | Arrays (`status`, `reason`, `limitNet`, `requestedAt`, `requestedBy`, `decidedAt`, ...; `reason`, `limit`, `text`), or `null` |
| `partnerEarnings` | What the partner earns, in total and per line (partner only) | `Commerce2CommissionService::getEarnings()` | Array of decimal strings with `lines` keyed by line id, or `null` |
| `deal`, `dealStages`, `dealStatusLabels` | The partner's deal and the stages to choose from (partner only) | `Commerce2DealService::project()`, `Commerce2DealService::getStages()` | Array (the deal as the API and webhooks give it), stage rows, labels by status |
| `dates`, `revisions`, `storeMessage`, `storeName`, `revision` | The header's dates, the earlier revisions, the store's message with a decline or return | the view class, `Commerce2QuoteService::getRevisions()` | `dates`: key => `[label, formatted time]`; `revisions`: arrays (`revision`, `lines`, `totalNet`, `status`, `storeMessage`, ...) |
| `currentCustomer`, `currentCustomerId`, `customerSelectHtml`, `customerFieldModes`, `customerMayBeUnnamed` | The customer dialog (partner, open quote) | `ConfigboxCommerce2Party::getCustomerOfAgent()`, `ConfigboxCustomerSelectHelper::getSelectHtml()`, `ConfigboxStorefrontCommerceHelper::getAccountFieldModes()` | A party row or `null`; HTML; field => mode |
| `showPrices`, `canAccept`, `acceptBlocker`, `blockerIsExplained`, `canDecideApproval`, `approvalBlocker`, `canSetCustomerPrices`, `partnerMayChangePrices`, `canEditCustomer`, `canAmend`, `canCopy`, `isExpired`, `isPartnerQuote`, `readerIsPartner`, `readerIsPartnerCustomer`, `acceptForCustomer`, `dealMayReopen` | What this reader sees and may do | `Commerce2QuoteService`, `ConfigboxCommerce2Partner`, `ConfigboxLinePrices` | Booleans; the blockers are sentences, `''` when nothing blocks |
| `url…` (`urlAccept`, `urlPdf`, `urlCustomerPdf`, `urlBack`, `urlOrder`, `urlSaveDetails`, `urlSetCustomerPrices`, `urlDeal`, `urlAmend`, `urlCopy`, …), `tokenField`, `formAttributes` | The addresses the links and forms use, the form token, the field-check attributes | `ConfigboxCommerce2Partner::getDocumentLink()`, `ConfigboxFormTokenHelper`, `ConfigboxFormIssuesHelper` | Strings |
| `notice`, `labelBack`, `acceptLabel`, `orderNumber`, `validUntil`, `validityLeft`, `expiredOn`, `dealClosedOn` | The one-time notice and ready-made words and dates | the view class | Strings, `''` for none |

For the customer of a sales partner, `quote`, `lines`, `taxesByRate` and `configsByLine` are copies at
the partner's prices (`ConfigboxLinePrices::customerPricedRows()`, the service `PartnerCustomerPrices`); the stored rows are untouched. The
template also asks a few helpers directly: `ConfigboxStorefrontCommerceHelper::getQuoteState()` for the
status badge, `ConfigboxAgentAccess::projectStoreApproval()` for an AI agent's order waiting for the
store. `selectionsByLine` holds each line's selections as the reader reads them
(`ConfigboxSelectionList::resolveLineConfigs()`), and `selectionPricesShown` whether answers may name
their prices on the page at all; `getLineSelectionsHtml($line)` renders a line's summary and **Your
Selections** (see [A line's selections](#a-lines-selections)).

### Data: the order

| On `$this` | What it holds | Comes from | Shape |
|---|---|---|---|
| `order` | The order: number, status, paid, totals, currency, reference, who placed it | `ConfigboxModelSalesOrder::getOrderForParty()`, which also checks that the visitor may see it | The row of `#__cbx_order`: the fields of the `sales-order` record (`generated/records/read/sales-order.php`), plus engine columns the model has no property for (`billing_address_snapshot`, `shipping_address_snapshot`, `approved_by_party_id`) |
| `lines`, `configsByLine` | The lines; per line (keyed by its id) what was chosen | `ConfigboxModelSalesOrder::getOrderLines()`, `getOrderLineConfigs()` | Rows of `#__cbx_order_line` and `#__cbx_order_line_config`: the `order-line` and `order-line-config` records |
| `taxesByRate` | The tax per frozen rate | `Commerce2QuoteService::getTaxesByRate()` | As on the quote |
| `billingSnapshot`, `shippingSnapshot` | The addresses as they were when it was ordered | The order's JSON columns | Arrays, or `null` |
| `hostOrderRef`, `hostCharges` | The host shop's order number and what it charges on top (Magento) | `ConfigboxStorefrontCommerceHelper::hostOrderRef()`, `hostOrderCharges()` | String; array `shippingNet`, `shippingTitle`, `taxOnTop`, `grandTotal`, or `null` |
| `paymentInstructionsHtml` | Bank transfer instructions while unpaid (the IBAN in groups of four, the amount in the order's currency - orders placed before keep what they were given) | The latest payment's stored answer (`#__cbx_payment`) | HTML string, or `null` |
| `paymentNote` | How the unpaid order is paid where the method showed no details (the invoice: "We'll send an invoice with payment details after your order is confirmed.") | The method's `getPaymentNote($settings)` (`Commerce2PaymentProvider`), read when the page is shown | String, `''` for none |
| `delivery`, `deliveryLater`, `deliveryFacts` | The delivery method as the order froze it; whether its cost is told later; the words under the delivery line | `DeliveryLines`, `DeliveryTexts` | `Rovexo\CbxCore\Sales\Delivery\DeliveryOption` or `null`; boolean; string |
| `shipments` | The order's parcels, each with carrier, number, state, expected day and events | `Shipments::getOfOrder()` | List of `Rovexo\CbxCore\Sales\Shipping\Shipments\Shipment`, empty for none |
| `statusLabels`, `approvedBy` | The status names; who approved the order | `ConfigboxCommerceEnums::orderStatus()`, `Commerce2QuoteService::projectParty()` | status => label; a name or `''` |
| `justPlaced`, `isPaid`, `isInPartnerArea` | The thank-you head (`placed=1`), paid, whether the page belongs to the partner area | the view class | Booleans |
| `urlBack`, `urlBackToList`, `urlContinueShopping`, `urlPdf` | The buttons' addresses | `ConfigboxCommerce2Partner`, `ConfigboxCommerce2CustomerArea` | Strings |

The rows are read straight from their tables, not through `getRecord()`, so they are plain objects with
the record's fields rather than the hydrated record classes, and numbers arrive as strings. The generated
shapes describe them all the same (see [Type generation](../../technical/com_configbox_type_generation.md)),
and so does [the KenedoModel](../../technical/com_configbox_kenedo_model.md) for the models behind them. A
store's own fields added through `model_property_customization/` are on the rows when their column is in
the same table (not when the field is stored in a table of its own). The same documents as a customer's AI agent reads them:
[`cbx_shop_get_quote`](../../technical/reference/storefront-mcp/cbx_shop_get_quote.md) and
[`cbx_shop_get_order`](../../technical/reference/storefront-mcp/cbx_shop_get_order.md); as the Commerce
API and webhooks give them: [quote](../../technical/reference/webhooks/payload-quote.md) and
[order](../../technical/reference/webhooks/payload-order.md).

To give a template more to show, override the view class or the model as
[Controllers & models](../com_configbox_overriding_controllers_and_models.md) describes, and read the
added value from `$this` in your template override.

## What a store can change

**Parts.** Each of these is loaded with `renderView()` (or `getViewOutput()`), so a file of the same name in
`data/customization/templates/<view>/` replaces it alone; on Joomla the site template's
`html/com_configbox/<view>/<part>.php` is looked at first. What it needs is on `$this`.

| Override | What it shows | Reads from `$this` |
|---|---|---|
| `commerce2quote/default.php` | The whole quote page: status panel, lines, totals, approval, accept form, partner prices, deal, parties, addresses, revisions. These are not parts of their own: change one and you copy the page | The properties documented at the top of `src/Sales/Views/Commerce2QuoteView.php`; the main ones `quote`, `lines`, `configsByLine`, `taxesByRate`, `showPrices`, `canAccept`, `acceptBlocker`, `approval`, `canDecideApproval`, `partnerEarnings`, `canSetCustomerPrices`, `deal`, `dealStages`, `customerParty`, `partnerInfo`, `billingSnapshot`, `shippingSnapshot`, `revisions`, `notice`, `tokenField`, `formAttributes` and the `url…` ones |
| `commerce2quote/customerdialog.php` | The dialog "Customer of this quote" (a sales partner who may change the customer) | `currentCustomer`, `currentCustomerId`, `customerSelectHtml`, `customerFieldModes`, `formAttributes`, `tokenField`, `urlSetCustomer` |
| `commerce2order/default.php`, `payment.php` | The order page; how an unpaid order is paid | The properties of `src/Sales/Views/Commerce2OrderView.php` |
| `commerce2order/tracking.php`, `trackingparcel.php` | The card "Where your order is"; one parcel of it | `shipments`; `shipment`, `shipmentPosition` |
| `commerce2order/delivery.php`, `deliveryinfolink.php` | The card "Delivery"; the link "Delivery information" | `delivery`, `deliveryLater`, `deliveryInfoPlace`; `urlDeliveryInfo` |
| `commerce2quotepdf/default.php` | The quote PDF for a direct customer | `quote`, `recipientLines`, `deliveryLines` |
| `commerce2quotepdf/partner.php` | The quote PDF of a sales partner | as `default.php`, and `customerLines` |
| `commerce2quotepdf/customer.php` | The partner's copy for its customer | as `default.php`, and `offeredByLines` |
| `commerce2quotepdf/order.php` | The order confirmation | as `partner.php` |
| `commerce2quotepdf/invoice.php` | The invoice ([PDF documents](../../technical/com_configbox_pdf_documents.md#the-invoice)) | `invoice`, `quote`, `shopData`, `documentTimeZone`, `recipientLines`, `deliveryLines` |
| `commerce2quotepdf/head.php` | The PDF's styles and letterhead | `pdfDocument`, which renders `pdfdocument/styles.php` and `pdfdocument/letterhead.php` (`shopData`, `shopCountryName`, `shopLogoPath`), shared by every store PDF and overridable there |
| `commerce2quotepdf/delivery.php` | The delivery address | `deliveryLines` |
| `commerce2quotepdf/meta.php` | Number, dates, references | `quote`, `layout`, `showPrices`, `hostOrderRef`, `documentDate()`, `issuedAt()` |
| `commerce2quotepdf/lines.php` | The lines and totals | `quote`, `layout`, `showPrices`, `b2b`, `taxRates`, `taxTreatment`, `hostCharges`, `showConfigurationCode`, `linePrices()`, `money()`, `getDiscountTax()` |
| `commerce2quotepdf/header_footer.php` | The footer of every PDF page: PHP drawing code, not HTML | `pdfPage`, `shopData`, `shopCountryName` |
| `emailtemplate/default.php` | The frame of every HTML e-mail | `emailContent`, `shopData`, `shopCountryName`, `useShopLogo`, `shopLogoUrl`, `shopLogoWidth`, `shopLogoHeight` |

The quote's and the order's PDF are written in the customer's language, whoever downloads them (see
[Technical details](#technical-details)). These PDFs do not load `custom.css` (the classic quotation does): restyle them by overriding
`commerce2quotepdf/head.php` or `pdfdocument/styles.php`. The column widths of `lines.php` and `meta.php` are
inline styles in those parts.

**Hooks the scripts read.** An override keeps them, or the page stops working:
`.commerce2-quote-detail-view`, `.commerce2-quote-notice`, `.commerce2-save-state`, `.commerce2-accept-control`,
`.commerce2-busy-form`, `.commerce2-partner-price-input`, `.commerce2-partner-price-cell`,
`.commerce2-partner-prices-state`, `.button-commerce2-set-customer-prices`, `.button-commerce2-reset-prices`,
`.button-commerce2-deal-lost`, `.button-commerce2-quote-edit-customer`, `#commerce2-quote-customer-dialog`,
`.commerce2-quote-customer-form`, `.commerce2-quote-customer-details`, and these attributes:

| Attribute | What it does |
|---|---|
| `data-quote-form="accept\|prices\|approval\|deal\|customer"` | `configbox/commerce2quotepage` sends the form without a page load |
| `data-quote-part="<name>"` | Replaced by the server's fresh copy after a field saved or **Apply** (`meta`, `facts`, `earnings-totals`, `commission-<line>`, `overage-<line>`, `price-note-<line>`). The script replaces every element whose name is also in the answer, so a part of the store's own with a name of its own stays up to date the same way |
| `data-autosave`, `data-details-url`, `data-prices-dirty` | Fields that save themselves, and the note that prices are not applied yet |
| `data-list-price` | `configbox/quotelineprices` (the unit price fields) |

**Data.** `$this->quote` and `$this->lines` are read with `SELECT *` from `#__cbx_quote` and
`#__cbx_quote_line`, so an overridden template can print a column a store added to those tables; a property
kept in a side table (`storeExternally`) is not in them, and the template loads it. Which customer and
address fields show and are required follows the store's **Customer fields** setting; the set of fields
itself is fixed (see below). All texts are `KText` keys.

**Events.** The general `onAfterStoreRecord`, `onAfterCopyRecord`, `onBeforeDeleteRecord` and
`onAfterDeleteRecord` fire when a quote, a line, a party or an address goes through its model. Webhooks
tell other systems what happened to a quote (`quote.requested`, `quote.prices_released`, `quote.accepted`,
`quote.declined`, `quote.returned`, the approval and deal events), after the fact.

**Not open today.**

- No observer event fires before or after a quote is priced, released, accepted, declined or approved, a
  line priced, the deal or the buyer's reference changed, or the customer of a quote changed: these steps
  write their rows directly.
- The quote page sends no DOM event: after accepting or another form it puts the page in place itself and
  starts only its own parts again, without `cbViewInjected`. Bind a script of the store's to the document.
- The customer dialog and its controller (`setQuoteCustomer()`) know name, kind, e-mail, phone and tax
  number only; a property a store adds to the party is not asked for. The search of the customer select
  looks at the names and the e-mail.
- Quote and order statuses, the kinds of PDF (`default`, `partner`, `customer`, `order`, `invoice`) and the
  table columns are fixed in code and templates.
- The content of the mails about quote prices (requested, released, declined) is built in PHP with inline
  styles; only its texts (language overrides) and the frame (`emailtemplate/default.php`) can be changed.

## Technical details

Where a coding agent looks:

- Change the markup: [Overriding views and templates](../com_configbox_overriding_views_and_templates.md), with the parts in [What a store can change](#what-a-store-can-change).
- Restyle: [the design guide](../com_configbox_storefront_design.md) for tokens and component classes, [Assets and AMD](../com_configbox_assets_and_amd.md) for `custom.css`.
- Add behaviour: [Assets and AMD](../com_configbox_assets_and_amd.md) for your own modules. The quote page puts its view in place itself and does not send `cbViewInjected`: bind your handlers to the document, as `commerce2quotepage.js` does. Server-side reactions in [Events and observers](../com_configbox_events_and_observers.md); what happens to a quote (requested, prices released, accepted, approval asked and decided, deal stage changed) is also sent as [webhooks](../../technical/com_configbox_webhooks.md#events).
- Change a text: [Language overrides](../com_configbox_language_overrides.md), with the keys above.
- Change what a request does: [Overriding controllers and models](../com_configbox_overriding_controllers_and_models.md) (controllers `commerce2quotes` and `commerce2order`).
- The order's payment instructions come from the payment provider: [Payment connectors](../com_configbox_payment_connectors.md).
- How the parts behave underneath: [the quote page's saves without page loads](../../technical/com_configbox_partner_area_and_quote_from_configurator.md#the-quote-page-saves-without-page-loads), [manual pricing, return and amend](../../technical/com_configbox_quote_pricing.md#amend-and-copy---the-buyers-side), [quote validity](../../technical/com_configbox_quote_validity.md), [line prices and the partner's own prices](../../technical/com_configbox_quote_line_prices.md), [the deal pipeline](../../technical/com_configbox_deal_pipeline.md), [approvals](../../technical/com_configbox_approvals.md), [AI agents' orders and the store's approval](../../technical/com_configbox_agent_access_and_order_approval.md), [the PDFs](../../technical/com_configbox_pdf_documents.md).
- What the screens are for: [US-4.9](../../functional/com_configbox_user_stories.md#epic-4--checkout), [US-5.4](../../functional/com_configbox_user_stories.md#epic-5--orders-invoices--post-purchase), [US-6.2 and US-6.4](../../functional/com_configbox_user_stories.md#epic-6--request-a-quote), [US-6a.4 to US-6a.8](../../functional/com_configbox_user_stories.md#epic-6a--sales-partners-and-company-accounts-commerce); what decides their variants: [price state](../../functional/com_configbox_storefront_screens.md#12-price-state-shown-on-request-or-hidden) and [who the visitor is](../../functional/com_configbox_storefront_screens.md#13-who-the-visitor-is).

- **The PDFs speak the customer's language.** A quote's PDF (also "PDF for me" and "PDF for customer" of a sales partner, and the store's copy in the back office) and an order confirmation are written in the language of the customer's shop account, whoever downloads them; dates, numbers and texts follow. A customer without an account language (a partner's customer without a login), or with a language the store does not offer any more, gets the language of the page. `Commerce2QuoteDocument::inCustomerLanguage()`; details in [PDF documents](../../technical/com_configbox_pdf_documents.md#the-language-of-a-commerce-quote-or-order).
- All quote and order addresses come from `ConfigboxCommerce2Partner::getDocumentLink()` (`helpers/commerce2partner.php`, map `DOCUMENT_ACTS`): someone in the partner area gets the partner-area address (`act=<act>`), a customer-area user the customer-area one for showing and PDF, everybody else the plain `controller=...&task=...` address. A template uses the view's `$this->url*` values, never builds them.
- Quote form tasks (`controller=commerce2quotes`): `acceptQuote`, `setCustomerPrices`, `decideApproval`, `saveQuoteDetails`, `amendQuote`, `copyQuote`, `setDeal`, `setQuoteCustomer`.
- `commerce2quotepage.js` sends every form marked `data-quote-form` (`accept`, `prices`, `approval`, `deal`, `customer`) by XHR (`output_mode=view_only`); the answer carries the page as the server renders it now. After a field saved on its own (`input[data-autosave]` in the accept form) or **Apply** of the partner prices it replaces only the `[data-quote-part]` elements, so nothing being typed is lost; after any other form it replaces the whole `.commerce2-quote-detail-view` and scrolls to `.commerce2-quote-notice`. The sending button gets `.is-busy` while it waits. Amend and Copy (`.commerce2-busy-form`) are plain posts. Keep the `data-quote-form` and `data-quote-part` names, `.commerce2-save-state`, `.commerce2-partner-price-input`, `[data-prices-dirty]` and `.commerce2-partner-prices-state` in an override.
- The customer dialog is opened by `.button-commerce2-quote-edit-customer` (its `data-bs-target`); `commerce2quotecustomer.js` reads the customers from the form's `data-customers` JSON and the fields by their names (`customer_id`, `customer_kind`, `customer_display_name`, `customer_email`, `customer_phone`, `customer_tax_id`).
- Line selections: see [A line's selections](#a-lines-selections).
- The customer dialog is its own part, `customerdialog.php`, which `default.php` renders with `renderView('customerdialog')`: a copy in `data/customization/templates/commerce2quote/customerdialog.php` replaces it alone, and a copied `default.php` still finds core's.
- A line's net and tax (`.commerce2-line-net`, `.commerce2-line-tax`) are before a discount on the whole quote or order: net × rate, as the line says. The discount stands below them, and the tax charged is the one per rate under it (`.commerce2-total-tax`). With such a discount the tax column therefore adds up to more than the tax charged.
- Quote blocks worth targeting: `.commerce2-accept-form`, `.commerce2-approval-form`, `.commerce2-amend-form`, `.commerce2-copy-form`, `.commerce2-deal-*` (partner deal stage), `.commerce2-quote-revision-entry`.
- Parcels: `.cbx-tracking` is the card, `.cbx-tracking-parcel[data-status]` one parcel with `.cbx-tracking-status`, `.cbx-tracking-steps` (`.is-reached`, `[aria-current]`), `.cbx-tracking-events` and `.cbx-tracking-link`. Delivery: `.cbx-order-delivery`.
- Order states: `.commerce2-order-paid.status-paid` / `.status-unpaid`; buttons `.button-commerce2-order-pdf`, `.button-commerce2-order-back`, `.button-commerce2-order-continue`.

The override paths per platform are in [Overriding views and templates](../com_configbox_overriding_views_and_templates.md); scripts in [Assets and AMD](../com_configbox_assets_and_amd.md).

## A line's selections

Each line of the quote and order pages (customer area and partner area alike) shows its answers as one
quiet line - the store's number of them (Settings, "Quote and order pages"), then "and 5 more
selections" - and **Your selections**, a disclosure that opens every question with its chosen answer:

- **By the product's pages**, in the pages' order, each page's title above its questions (only when there
  is more than one group). Within a page the selections keep the order they were frozen in.
- **In the reader's language** where the question and the answer still exist: their titles are read from
  the catalogue by their ids (`cbx_strings` (old name `configbox_strings`), types 4 and 5; page titles type 3), falling back to the
  store's main language. A question or answer **deleted since** shows as it was frozen with the line, in the
  language the document was made in, and a question whose page is gone stands in a last group without a
  title. A value the customer typed (no answer) is always the frozen one.
- **The answer's price** only where every gate lets it through: the page shows money (a released quote,
  an order), the reader is not the customer of a sales partner, the customer group may see prices, the
  product shows prices and question prices (`ConfigboxConfiguratorApiHelper::productPriceVisibility()`,
  fails closed), and the line has no price of its own. A price of 0 stays empty. Net, in the document's
  currency, like the line's own column.

**The configuration code** stands under the line's title (setting **Show the configuration code to customers**), from
`ConfigboxSelectionList::renderCode()` with the template `selectionlist/code`.

Extension points:

| What | Where | What it needs on `$this` |
|---|---|---|
| The whole block (summary, button, panel) | `templates/selectionlist/line.php` | `items`, `groups`, `configurationCode`, `showPrices`, `doc`, `listClass`, `targetId` (the panel's id) |
| The summary line alone | `templates/selectionlist/line_summary.php` | `items` (each `label`, `valueHtml`), `listClass`; `ConfigboxSelectionList::split()` for the store's number |
| The open list alone | `templates/selectionlist/line_details.php` | `groups` (each `pageId`, `title`, `items` with `questionId`, `answerId`, `pageId`, `question`, `answer`, `priceNet`, `downloadUrl` - the customer's file, `null` for none), `configurationCode`, `showPrices`; `getPriceHtml($priceNet)` gives the formatted price or `''`, `showsGroupTitles()` whether to print page titles |
| What a line shows | override the view class `ConfigboxViewCommerce2quote` / `ConfigboxViewCommerce2order` (`getLineSelectionsHtml($line)`), or `ConfigboxSelectionList` (`resolveLineConfigs()`, `groupByPage()`, `linePricesShown()` - all `public static`, the title lookups `protected`) | |

Stable hooks: `.cb-line-selections` (the block), `.cb-line-selections-toggle` (a `button.cb-disclosure` with
`aria-expanded` and `aria-controls`), `.cb-line-selections-panel` (closed by `[hidden]`), the table
`.cb-line-selections-table` with `tbody.cb-line-selections-group[data-page-id]`, `tr.cb-line-selections-page`,
`tr.cb-line-selection[data-question-id]` > `.cb-line-selection-question`, `.cb-line-selection-answer`
(a file in it: `a.cb-line-selection-file`),
`.cb-line-selection-price`, and `tr.cb-line-selections-code`; the summary `ul.commerce2-line-config` >
`li.cb-selection`, `li.cb-selection-more`. Opening and closing dispatches `cbx:disclosure` (bubbling,
`detail.open`) on the button - listen on the document. The look uses the storefront tokens (`--cb-ground`,
`--cb-text-muted`, `--cb-text-sm`, ...) and `.cb-summary-table`; `custom.css` wins over it. Texts: "Your
Selections", `COMMERCE2_PDF_CONFIGURATION_CODE`, `SELECTIONS_MAIL_MORE` / `SELECTIONS_MAIL_ONE_MORE`.
Without JavaScript the list shows open. Pinned by `tests/specs/frontend/line-selections.spec.ts` (LSEL-05
replaces `line_details`).

What cannot be changed without code: which selections count (`show_in_overviews`, a setting of the question)
and the price gates above - they are the same everywhere a price shows.

## Settings that change it

| Setting | Where | Effect |
|---|---|---|
| **Pricing of new quotes**; a partner's **Pricing** | Settings › Quotes; company record | Price requested or priced |
| Quote validity | Settings › Quotes | Valid until |
| **Sales partners may change prices for their customers** | Settings, customer group, company | Editable partner prices |
| **Partners need to name their customers** | Settings › Sales partners | "Without naming a customer" |
| **Enable checkout** | Customer group | Accept or "To order, please contact us." |
| **Show the configuration code to customers** | Settings | Configuration code per line |
| **Selections shown before 'Show all'** | Settings › Quote and order pages | Answers in a line's summary line before "and N more selections" (the back office's quote and the classic pages: before "Show all") |
| Deal stages | Back office › Deal stages | The partner's deal |
| Company limits | Customer area › Company | Over-limit and approval |

## Easy to overlook

- A quote's total reads "follows" in lists until prices are released.
- The PDF is in the customer's language, not the reader's: a partner working in English downloads a German
  customer's quote in German.
- Partner earnings show only once prices are released.
- Members of a company see net totals; private customers see the total.
- Flows: [Requesting a quote](flows.md#requesting-a-quote-and-turning-it-into-an-order),
  [Quoting for a partner's customer](flows.md#quoting-and-ordering-for-a-partners-customer),
  [Buying as a team](flows.md#buying-as-a-team-with-limits-and-approval).
