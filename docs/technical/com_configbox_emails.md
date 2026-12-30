# E-mails: the store's frame, plain text as HTML, absolute addresses

> **Scope:** how every e-mail ConfigBox sends gets its look (logo, store details), how mails written
> as text become HTML, and how addresses in a mail are made absolute · **Last reviewed:** 2026-12-13

---

## 1. The mails and where they are written

| Mail | Written in | Content |
|---|---|---|
| Order notifications per status (order placed, paid, shipped, quotation …) | `observers/Notifications.php` from the notification records (admin: Notifications) | HTML the store writes, with placeholders and `{element_…}` snippets |
| Invoice | `ConfigboxModelInvoice::sendInvoiceEmail()` | `views/emailinvoice` |
| Commerce orders: order received, payment received, shipped, cancelled - to the customer; new order and payment received - to the store (3.8.365) | `ConfigboxCommerce2OrderMail` | `views/commerce2ordermail` ([section 6](#6-commerce-order-e-mails)) |
| Customer registration (a link to choose the password, never the password - 3.8.365), password change code | `ConfigboxUserHelper::sendRegistrationEmail()`, `ConfigboxControllerUser` | `views/emailcustomerregistration`, a text |
| Invitations (new and existing accounts) | `ConfigboxInvitationHelper` | HTML with a button |
| Company account requests: to the store, received, approved / declined | `ConfigboxCommerce2CustomerMail` | text |
| Sales partner applications: to the store, received, declined, welcome | `ConfigboxCommerce2PartnerMail` | text (the welcome text is the store's own, per language) |
| AI agent use and agent orders: to the store, to the person, the decisions | `ConfigboxAgentAccessMail` (agentaccessmail.php, sends through the partner mail) | text |
| Order approval inside a company: approval needed, approved / declined | `ConfigboxCommerce2Mandate` | text |
| Manual pricing: a quote waits for prices (to the pricers), a quote request returned or declined (to the buyer) - 3.8.190 | `ConfigboxQuotePricing` (`composeRequestMail()`, `composeDeclineMail()`) | HTML with a button |

Apart from those two mails of manual pricing and the order mails of section 6, the Commerce 2 quote and order flows
(`commerce2quote`, payments) send no mail of their own; they announce events by webhook. Out of this frame on purpose: the AI advisor's outreach mails
(`chatoutreach.php`, plain text to the store) and the review notifications (`src/Store/Models/ReviewsModel.php`).

All of the table go out as HTML in the store's frame.

## 2. The frame

`views/emailtemplate` (`ConfigboxViewEmailtemplate`, template `default.php`; override it in the
customization like any template). It reads Store information:

- **Header:** the logo (`shoplogo`), fitted into 240 × 48 CSS pixels (upload it 2-3× larger, it
  is shown at the fitted size), else the shop name as text. The header band stays white in a dark
  mail theme, so a logo drawn for light backgrounds stays legible.
- **Content.**
- **Footer:** shop name; address, ZIP, city, country on one line; phone, e-mail (link), website
  (link), fax; company owner, VAT number, commercial register, legal venue. Every line only when
  filled in.

Built for mail clients: nested tables, inline styles, 600px wide, no external stylesheet, no web
fonts. The `<style>` block adds the narrow layout (≤ 620px) and a dark scheme
(`prefers-color-scheme`) for the clients that read it; clients that ignore it get the light mail.

`ConfigboxMailHelper` (helpers/mail.php):

| Method | Does |
|---|---|
| `frame($html)` | the content in the frame - the whole mail document |
| `frameText($text)` | `frame(textToHtml($text))` - what the Commerce 2 senders use |
| `textToHtml($text)` | escaped; a blank line starts a paragraph, a line break stays one; `http(s)://` addresses become links (trailing punctuation stays outside) |
| `makeUrlsAbsolute($html, $base = null)` | below |
| `getSiteBase()` | the site's address for mails (below) |

The text-written senders keep their test seam: `$dispatched[]` carries `body` = the text as written
and `html` = what was sent.

The order mails' order overview and configured-products blocks are the `record` and `position`
views. With **Show the configuration code to customers** on, each line names its
frozen configuration code under the title - see
[PDF documents](com_configbox_pdf_documents.md#the-configuration-code).

## 3. Absolute addresses

A mail is read far from the site, so `/images/plan.png` or `images/plan.png` points nowhere there.
`ConfigboxViewEmailtemplate::getViewOutput()` runs `makeUrlsAbsolute()` on every framed mail, and the
notifications run it once more for a mail sent without the frame (`doNotWrap`).

- Rewritten: `src`, `href`, `background`, `poster` attributes and CSS `url()` values that are
  relative - root-relative (`/x` → scheme + host + `/x`), path-relative (`x`, `./x` → site address +
  `/x`) and protocol-relative (`//cdn/x` → the site's scheme).
- Left alone: anything with a scheme (`http:`, `https:`, `mailto:`, `tel:`, `data:`, `cid:`), `#anchors`,
  `{placeholders}`, and every other bit of the text.
- The base: `KenedoPlatform::getUrlBase()` without `/administrator`. When that is no full address -
  a mail sent from the command line of a site nobody has opened yet - or a host under the reserved `.invalid`
  domain (Joomla's console uses `joomla.invalid`), the store's **Website** is used, and addresses
  the platform already wrote with the placeholder host are moved onto it.

Until December 2026 only the order notifications did this, with a search-and-replace of the path
string through the whole mail (which also changed the same text anywhere else), two slashes after
the host for root-relative paths, a CSS pattern that matched nothing useful, and `data:`/`mailto:`
addresses prefixed. Invitations, invoices and registration mails were never processed, so their logo
was relative whenever the request had no host.

## 4. Notification texts

Placeholders are the record's field names: `{order_id}`, `{billing_first_name}`, `{shopname}`, … and
snippets `{element_order_overview}`, `{element_store_information}`. The snippet pattern matches the
name only (`[A-Za-z0-9_-]+`); it used to run greedily to the last `}` of the line, so a snippet
followed by another placeholder on the same line was never replaced.

## 5. Buttons in the text-written mails

Since 3.8.365 the approval, company-request and agent-order mails carry one button for what the reader does
next ("Approve or decline", "View your request", "Check out", "View your order"), with a small fallback link below
it for mail clients that hide buttons: "Open in the back office" for the store's and approvers' mails into the back
office (`ConfigboxMailHelper::getBackOfficeLinkText()`), the address itself when it is short (up to 60 characters),
else "Open the page" - a long address with its tokens helps nobody. The text stays as it was:
`ConfigboxMailHelper::frameTextWithButton($text, $url, $label, $linkText = null)` puts the button where the text names
the address (a line of its own, or after "label:") and appends it when the text has none; the line that led to the
address becomes a sentence ("Approve or decline it here." - the colon a full stop), so nothing points at nothing.
The plain-text part keeps the address. `buttonWithLink()` and `smallLink()` are the parts.

**Greeting without a name:** `ConfigboxMailHelper::fillPlaceholders($text, $values)` fills the placeholders; when
`{name}` is empty or only an e-mail address, the first line goes without it - "Hello {name}," becomes "Hello,",
"Guten Tag {name}," "Guten Tag,". The agent, account-security and webhook mails and a store's own order-mail text
use it. The amounts in these mails are
formatted in the quote's currency (`cbdocprice()`); the approver's intro is the new text
`COMMERCE2_APPROVAL_MAIL_INTRO_TOTAL`, so an old override of `COMMERCE2_APPROVAL_MAIL_INTRO` cannot print a raw number.

## 6. Commerce order e-mails

`ConfigboxCommerce2OrderMail` (helpers/commerce2ordermail.php) mails a Commerce order's moments: **on for new and
existing stores**, each mail switched off or given its own subject and text in **Settings → Order e-mails**
(property type `ordermails`, settings `order_mail_<kind>` and `order_mail_<kind>_<subject|text>_<tag>`).

| Kind | To | When |
|---|---|---|
| `customer_received` | the customer | an order exists: the checkout (invoice, on account, a paid online payment), a quote accepted (also by a partner, an AI agent, an approval, PunchOut, a direct order). With the payment still open it says what comes next and the payment details (bank transfer, invoice note, on account); paid, it says both - then no `customer_paid` follows |
| `customer_paid` | the customer | the payment arrives later (`Commerce2PaymentService::applyOutcome()`, also "Mark as paid") |
| `customer_shipped`, `customer_cancelled` | the customer | the status becomes shipped / cancelled (`ConfigboxModelSalesOrder::store()`) |
| `store_new_order`, `store_paid` | Email Sales (Store information), in the back office's language | as the customer's two; the subject starts with the order number |

**The PDF:** "order received" carries the order confirmation as a PDF (`Commerce2QuoteDocument::getOrderPdf()`, named after the order number) when the customer's group has **Quote PDF attachment in notification** (`quotation_email`) - the switch the classic notifications attach their PDF by. `$mail['attachPdf']` in `onConfigboxCommerceBeforeOrderMail` changes it per mail.

**Payment method:** its name in the recipient's language (the method's translatable name, else the store's main
language's - `ConfigboxModelPaymentProvider::getTitleForReader()`). The bank details are the ones the checkout stored
with the payment attempt, in the checkout's language, as the order page shows them.

**Tracking:** the shipped mail links the tracking number to the carrier's page when the order's Carrier is one
`ConfigboxCommerce2OrderMail::getTrackingPages()` knows (DHL, DHL Express, UPS, DPD, GLS, FedEx, Austrian Post -
compared without case, spaces or punctuation). `onConfigboxCommerceTrackingUrl` (`&$url, $carrier, $trackingNumber,
$order`) adds a carrier or changes the page; '' takes the link away. Only http(s) addresses are linked.

**The built-in text:** "Show the built-in text" in the settings (`configbox/properties/orderMails`) puts the built-in
subject and text of that language into the empty fields (then the bubbling event `cbOrderMailDefaultShown`, detail kind and language); `getDefaultText()` gives the order-received mail's sentence
that fits every payment state ("We let you know when your order is on its way."), the store's mails have none.

**Silent:** an order that waits for its payment (P- number; the mail comes when it becomes the order), the host's
own checkout (Magento), imported orders, and the sample data seeder (`$suspended`).

**Who:** the person who placed the order (`author_party_id`) - a partner ordering for a customer gets it, the
customer nothing; for an order the store's staff placed, the customer. A PunchOut order sends no customer mail (the
store's mail goes). Language: the person's account, else their shop account; time zone of the account; the order's
currency. The approval and agent mails that would say "it is ordered" step back when the order mail goes to the same
person (`takeOver()`): that one mail then says "X approved it" / "We have accepted the order your AI agent placed",
with the approver's note.

**Once:** the moments are noted while the order is made (`orderCreated()`, `paymentReceived()`,
`statusChanged()`), after the transaction commits, and sent from one shutdown function reading the order as it is
then - so a checkout that changes addresses after accepting a quote mails the final ones, and an order made and
paid in one request gets one mail. Each mail claims a row of `#__cbx_order_mail` (UNIQUE order + kind) first: a
payment outcome applied twice, a webhook replay, two requests at once send it once. A mail that fails is logged
(status `failed`, the KLog error log) and never stops or slows the order. The order's page in the back office lists
the rows with **Send again** (**Send now** for a mail that never went out;
`ConfigboxCommerce2OrderMail::resend()`, task `salesorders.resendOrderMail`), which
sends the mail as it would be written now, also when it is switched off.

**Parts** (override in `templates/commerce2ordermail/`): `default.php` (the customer's mail: heading, next step,
`summary`, the button, then `lines`, `totals`, `addresses`, `payment`) and `store.php`. The view
`ConfigboxViewCommerce2Ordermail` prepares `$this->order`, `lines`, `taxes`, `isPaid`, `orderDate`,
`totalFormatted`, `payment*`, `carrier`/`trackingNumber`/`trackingUrl`, `buttonUrl`/`buttonLabel`, `heading`, `next`, `subject`. Events: see
[Events](../customization/com_configbox_events_and_observers.md) - `onConfigboxCommerceOrderCreated`,
`onConfigboxCommerceOrderPaid`, `onConfigboxCommerceBeforeOrderMail`, `onConfigboxCommerceTrackingUrl`.

**Look:** one heading, one sentence of what comes next, number · date · total in one line, one button "View your
order"; then the lines (product bold, quantity and selections muted below, the amount right - under the name on a
phone), net/tax/total, both addresses, the payment. No pictures. Made of fluid blocks rather than media queries, so
the total and the button are on a phone's first screen; muted text by opacity, so a forced dark scheme keeps it
readable.

## 7. Commerce quote e-mails

`QuotePricingMails` (`src/Pricing/QuotePricing/`; `ConfigboxQuotePricing::compose...Mail()` forwards to it) writes the mails about a quote request with the view `ConfigboxViewCommerce2Quotemail`. Templates
(override in `templates/commerce2quotemail/`): `requested.php` (to the people who price quotes), `released.php` (the
prices are set) and `declined.php` (declined, or sent back for changes: `$this->kind` is `declined` or `returned`), with
the parts `facts.php` and `lines.php`. On `$this`: `quote` (the row), `subject`, `intro`, `facts` (label => text), `lines`
(`title`, `code`, `quantity`), `storeMessage`, `nextText`, `footer`, `buttonUrl`, `buttonLabel`, and the colours `accent`,
`muted`, `rule`.

Before one is sent, `onConfigboxCommerceBeforeQuoteMail` gets it; the account, sales partner, approval, invitation, AI
agent, account security and customer webhook mails fire `onConfigboxCommerceBeforeMail`. Both run in
`ConfigboxMailHelper::askStore()`; `ConfigboxMailHelper::sendToAll()` sends from the store's sales address and logs what
fails. The signatures: [Events](../customization/com_configbox_events_and_observers.md).

## 8. Tests

- `tests/specs/frontend/commerce2-customer-area.spec.ts` C2-CUSTREQ-03: the applicant's mail is sent
  as a whole HTML document, the store name in the footer, every `src`/`href` absolute, the logo by
  its full address when one is set.
- `tests/specs/frontend/order-emails.spec.ts` OM-01…08: the order mails through Mailpit - invoice, paid online
  (one mail), a replayed webhook, German, a partner's customer, switched off, an observer, the store's own text with
  "Show the built-in text" and Send again, tracking links with a store's own carrier.
- `tests/specs/frontend/registration-password-link.spec.ts` RPL-01…03: the account mail's link, never a password,
  and a store's template of before.
- Rendering all of them by hand: send one of each from a dev site to Mailpit (DDEV) and look at them
  at desktop width, at 375px and with a dark scheme.
