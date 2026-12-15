# E-mails: the store's frame, plain text as HTML, absolute addresses

> **Scope:** how every e-mail ConfigBox sends gets its look (logo, store details), how mails written
> as text become HTML, and how addresses in a mail are made absolute · **Last reviewed:** 2026-12-13

---

## 1. The mails and where they are written

| Mail | Written in | Content |
|---|---|---|
| Order notifications per status (order placed, paid, shipped, quotation …) | `observers/Notifications.php` from the notification records (admin: Notifications) | HTML the store writes, with placeholders and `{element_…}` snippets |
| Invoice | `ConfigboxModelInvoice::sendInvoiceEmail()` | `views/emailinvoice` |
| Customer registration, password change code | `ConfigboxUserHelper::sendRegistrationEmail()`, `ConfigboxControllerUser` | `views/emailcustomerregistration`, a text |
| Invitations (new and existing accounts) | `ConfigboxInvitationHelper` | HTML with a button |
| Company account requests: to the store, received, approved / declined | `ConfigboxCommerce2CustomerMail` | text |
| Sales partner applications: to the store, received, declined, welcome | `ConfigboxCommerce2PartnerMail` | text (the welcome text is the store's own, per language) |
| AI agent use and agent orders: to the store, to the person, the decisions | `ConfigboxAgentAccessMail` (agentaccess.php, sends through the partner mail) | text |
| Order approval inside a company: approval needed, approved / declined | `ConfigboxCommerce2Mandate` | text |
| Manual pricing: a quote waits for prices (to the pricers), a quote request returned or declined (to the buyer) - 3.8.190 | `ConfigboxQuotePricing` (`composeRequestMail()`, `composeDeclineMail()`) | HTML with a button |

Apart from those two mails of manual pricing, the Commerce 2 quote and order flows
(`commerce2quote`, payments) send no mail of their own; they announce events by webhook. Out of this frame on purpose: the AI advisor's outreach mails
(`chatoutreach.php`, plain text to the store) and the review notifications (`models/reviews.php`).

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
views. With **Print the configuration code on quotes, orders and invoices** on, each line names its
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
  a mail sent from the command line or a scheduled task - or a host under the reserved `.invalid`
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

## 5. Tests

- `tests/specs/frontend/commerce2-customer-area.spec.ts` C2-CUSTREQ-03: the applicant's mail is sent
  as a whole HTML document, the store name in the footer, every `src`/`href` absolute, the logo by
  its full address when one is set.
- Rendering all of them by hand: send one of each from a dev site to Mailpit (DDEV) and look at them
  at desktop width, at 375px and with a dark scheme.
