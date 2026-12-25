---
sidebar_label: "Documents & branding"
sidebar_position: 19
description: "Every e-mail and PDF the store sends carries its logo and company details — one A4 design for quotes, order confirmations, invoices and production sheets, mails framed for any mail program, and the configuration code on every line."
---

# Latest features: documents and branding

**Everything the store sends looks like it comes from your company.** Every e-mail arrives in one
frame with your logo and your company details; every PDF — quote, order confirmation, invoice,
production sheet — shares one A4 design with your letterhead, and can print the configuration code a
production line reads.

← [Back to Latest features](README.md)

## At a glance

**Value:** Professional, branded quotes, invoices and e-mails out of the box — with the details your
customers' accounting and your production need.

**For:** merchant · B2B buyer and sales partner (who receive and forward the documents).

**Problem it solves:** Shop plugins often send plain-text mails and generic PDFs that look nothing like
the company's own paperwork, and business customers have to ask for the details (VAT number, bank
details, configuration) the documents should carry.

**Key benefits:**
- Your logo heads every e-mail and every PDF; your company details sit in the footer.
- One consistent A4 design for all documents, from quote to production sheet.
- Mails that read well in any mail program, including on phones and in dark mode.
- The configuration code on every line, so a document says exactly what to build.
- Documents are safe: text a customer typed is printed as text.

**Proof points:**
- **Eight document types share one design**: the classic quotation, order slip and production sheet,
  the Commerce quote, sales partner quote, the copy for a partner's customer and the order - and the
  invoice, which is rendered by the same Commerce document templates as the quote and the order.
  → [PDF documents](../../technical/com_configbox_pdf_documents.md)
- **An invoice with what the law asks for** (Germany § 14 UStG, Austria § 11 UStG): invoice number and
  date, delivery date, both VAT IDs, the net amount, rate and tax per rate, discounts as lines, the note
  on a tax-exempt intra-Community or export supply, and how to pay - paid on, cash on delivery, or a
  bank transfer (the Swiss QR-bill counts as one) with the due date from a payment term setting and
  the bank account. In the customer's language and time zone; the totals are never split across pages.
  → [Admin Guide: issue invoices](../../admin-guide/orders/issue-invoices.md)
- **A4 at 150 dpi**, letterhead with logo and store details on the first page, and a footer with
  address, contact, company and bank details on every page.
- **E-mails in one frame**: 600 px wide, logo on top, store details at the bottom, a narrow layout for
  phones and a dark scheme. → [E-mails](../../technical/com_configbox_emails.md)
- **The configuration code** (for example `CT-OAK-ABS-BLK-900`) is made for every configuration - from a pattern, from the
  SKUs, or by a system of the store's own - and shows in the cart, on quotes, orders, invoices and order mails. When the
  other system is down, the order still goes through, and staff fetch the code later with one click.
  → [Configuration codes](../../admin-guide/products/configuration-codes.md) · [for developers](../../customization/com_configbox_configuration_codes.md)
- **The PDF renderer runs no PHP or JavaScript** found in a document.

**What sets it apart:**
- One shared template set: restyling it in the customization layer restyles every document at once.
- Net and gross documents follow the customer's group, with one tax line per rate that names the net
  amount it is charged on.

**Platforms:** Joomla: built and tested · WordPress: ships (same application), not separately verified
· Magento 2: the CBX quote documents and mails ship; Magento sends its own order and invoice
documents.

**Status:** The shared A4 design and the configuration code on documents landed on 2026-12-13; the
invoice moved onto the Commerce document templates the same day.

**Visuals:**
- [An e-mail in the store's frame](../../admin-guide/settings/img/store-information-in-an-email.webp)
- [An invoice with logo and footer](../../admin-guide/settings/img/store-information-in-a-pdf.webp)
- [The Store Information screen](../../admin-guide/settings/img/store-information.webp)

---

## What you can do with it

- **Set the store's identity once** — name, logo, address, contact, bank details, VAT number,
  commercial register, legal venue — on the Store Information screen; every document and mail uses it.
  → [Admin Guide: keep your store information current](../../admin-guide/settings/keep-store-information-current.md)
- **Every mail the store sends** — order confirmations, payment and shipping notices, invitations,
  account requests and their answers, approval requests, sales partner and AI agent notices — comes in
  the same frame.
- **Every PDF** carries the letterhead and footer; the address blocks name the parties (customer,
  sales partner, "for customer") and a details block holds number, dates, reference and cost centre.
- **Show the configuration code to customers** with a switch in Settings › Quote and order pages (off by default).
- **Invoices for checkout (Commerce) orders** - made when the order is paid or with **Issue invoice**, one number
  series with the classic invoices, downloadable by the customer under *Documents* on their order page; with an
  **e-invoice** in the store's format (ZUGFeRD / Factur-X inside the PDF, XRechnung, Peppol BIS) and the buyer
  reference (Leitweg-ID).
  → [Admin Guide: e-invoicing](../../admin-guide/orders/e-invoicing.md)
- **Refunds and credit notes** - mark order lines as refunded; your own credit note PDF goes to the customer's order
  page; the One-Stop Shop return corrects the refund's quarter.
  → [Admin Guide: refunds and credit notes](../../admin-guide/orders/refunds-and-credit-notes.md)
- **Issue invoices** for classic-checkout orders - automatically when paid, after you release them, or
  uploaded - with a payment term that prints the due date.
  → [Admin Guide: issue invoices](../../admin-guide/orders/issue-invoices.md)

## Requirements and limits

- Use a wide logo, uploaded two to three times larger than shown, that reads on white.
- PDF attachments of order notifications that a store wrote itself keep their own templates.
- Invoices already released keep the look they were made with. The store makes no credit notes itself: you upload
  the one from your accounting program to the refund. An invoice with a second tax that is not VAT (GST + PST) gets
  no e-invoice - EN 16931 knows VAT only. Peppol e-invoices are made, not sent (that needs an access point provider).

## Where to read more

- [PDF documents, technically](../../technical/com_configbox_pdf_documents.md)
- [E-mails, technically](../../technical/com_configbox_emails.md)
- [Admin Guide: set up order e-mails](../../admin-guide/orders/set-up-order-emails.md)

---

*Next: [prices and tax display](prices-and-tax-display.md) · [accounts and sign-in](accounts-and-sign-in.md) ·
[back to Latest features](README.md)*
