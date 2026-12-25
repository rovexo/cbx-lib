---
sidebar_position: 3
sidebar_label: Issue invoices
description: Switch invoicing on, choose when invoices are made for checkout orders and classic orders, set the numbering and payment term, and know what the invoice PDF says.
---

# Issue invoices

> **Audience:** store admins, back-office staff · **Scope:** the invoices of orders - placed in the checkout (Commerce) or in the classic checkout · **Last reviewed:** 2026-12-21

> **Best effort, not legal or tax advice.** We researched these rules carefully and keep them up to date as well as we
> can. Still, laws differ from country to country, they change, and only you know your business. Nothing in CBX is
> legal or tax advice, and CBCRV LLC, the licensor of CBX, takes no responsibility for whether your store meets the law.
> Please have your setup checked by your own lawyer or tax adviser.
>
> **Rules last checked:** 21 December 2026 · [Why we say this](../legal-and-tax/README.md#why-we-say-this)

**What this does** — The store numbers and makes an invoice PDF for an order, stores it, offers it to
the customer in their account and, if you want, e-mails it. The invoice has the same A4 design as the
store's quotes and order confirmations: your letterhead and logo, the customer and details blocks,
one line per item with its configuration, the totals with the tax per rate, and your company and bank
details in the footer.

**Not on Magento 2.** There the orders and their invoices are Magento's own; CBX makes no invoices.

## Before you start

- **Store Information** is complete: company name, address, VAT number, commercial register, bank
  (IBAN, BIC). The invoice prints what is there and leaves out what is empty.
  → [Keep your store information current](../settings/keep-store-information-current.md)

## In CBX or elsewhere?

> **Available from CBX 4.1.0.** CBX 4.0.x has no switch in Settings › Legal and tax.

The switch is **Invoices for checkout orders** in **Settings › Legal and tax** (its modes are below). The law asks you
to issue an invoice - in the EU to every business customer and, in many countries, on request to consumers - but not
to issue it from CBX.

- **Make them in CBX** (recommended) when CBX is where your orders are: the invoice is made the moment an order is
  paid, carries the right tax notes (reverse charge, export, exemption, the VIES consultation number), and the
  customer finds it in their account. E-invoices need it.
- **Turn it off** when your accounting or ERP software makes the invoices from the orders - two programs numbering
  invoices would break the series. Refunds and credit notes stay available with invoices off; existing invoices stay
  downloadable.
- **US stores:** there is no general invoice duty; business customers usually want one anyway.

**One series, no gaps.** Invoice numbers must be unique and follow one another (EU VAT Directive, Art. 226). CBX uses
one series for checkout and classic orders. If you move invoicing to CBX from another program, start the series
after that program's last number - or with a prefix of its own.

**How long to keep invoices** *(to be checked by an adviser for your country)*:

| Country | Period |
|---|---|
| Germany | 8 years (§ 14b UStG, since 1 January 2025; before: 10) |
| Austria | 7 years (§ 132 BAO) |
| Switzerland | 10 years (Code of Obligations, Art. 958f) |
| United Kingdom | 6 years (VAT records) |
| Canada | 6 years from the end of the year (CRA) |
| Other EU countries | 5 to 10 years, by country |

CBX keeps every invoice it made (Settings › Data protection › *Keep orders for* protects them when you anonymise a
customer - 10 years by default).

## Orders of the checkout (Commerce)

> **Available from CBX 4.1.0.** CBX 4.0.x makes no invoices for orders of the checkout.

Every order placed in the checkout - by a customer, a company account, from a quote or by an AI agent - gets an
invoice of its own besides its order confirmation.

1. Go to **Settings › Invoicing** and choose **Invoices for orders**:
   - **When the order is paid** - the invoice is made as soon as the order is paid: the payment service confirmed
     it, or you pressed **Mark as paid**. New stores start with this.
   - **By hand on the order** - you press **Issue invoice** on the order. Stores that had ConfigBox before
     3.8.410 start with this, so nothing changes for them until they decide.
   - **Off** - the store makes no invoices, for example because your accounting program does.
2. Set **Invoice Number Prefix**, **Invoice Number Start**, **Payment term in days** and **Send invoice via
   email** as below - they apply to both kinds of orders. The orders of the checkout and the classic orders share
   **one number series**: the next invoice gets the next free number, whichever kind of order it is for.
3. If your customers want e-invoices, choose a format in **Settings › E-invoicing**.
   → [E-invoicing](e-invoicing.md)
4. Open an order (**Commerce › Orders**). The **Invoice** card shows the number, the date and the e-invoice
   format, or **Issue invoice** when there is none yet. **Invoice** at the top of the order downloads the PDF and,
   with an e-invoice format that is a file of its own, the XML.

The customer finds the invoice on their order page under **Documents** (Invoice (PDF), and E-invoice (XML) when you
offer it), and gets it by e-mail when **Send invoice via email** is on.

The invoice of a checkout order says what the classic one says (see below), plus the **buyer reference**
(Leitweg-ID) and the customer's own reference when the order has them, the names of the taxes (GST, PST, ...) on
their own lines, the certificate of a tax-exempt customer, and as **delivery date** the day the order was shipped
(the issue date while it is not shipped). An order that waits for its online payment, or a cancelled one, gets no
invoice.

## Orders of the classic checkout


1. Go to **Settings › Invoicing** and switch **Enable Invoicing** on.
2. Choose **Invoice Generation**:
   - **Automatic** - the invoice is made the moment an order gets the status **Paid**.
   - **Automatic after Clearance** - you release it on the order screen with **Generate and
     release**, for example once a bank transfer is in, or for a business customer who pays later.
   - **After Manual Upload** - you upload a PDF made elsewhere (your accounting program) on the order
     screen.
3. Set the numbering: **Invoice Number Prefix** (for example `RE-2026-`) and **Invoice Number Start**
   (the first serial). Numbers then go up by one for each invoice, without gaps.
4. Set **Payment term in days** (for example 14). An invoice for an order that is not paid yet then
   names the due date and asks for payment by that day. At 0 it asks for payment on receipt.
5. Switch **Send invoice via email** on if the customer should get the PDF as an attachment when it is
   made.
6. To see one, open an order (**Orders › Display**): the **Invoice** box downloads it, or releases or
   uploads it depending on the mode.

## What the invoice says

| Part | What it shows |
|---|---|
| Letterhead | your logo, store name, address, contact and VAT number |
| Customer | the billing name, company, address and the customer's VAT number |
| Details | invoice number, issue date (the day it was released), delivery date, order number and date (with its time zone), customer number, payment method, due date (when not paid yet) |
| Delivery address | only when it differs from the billing address |
| Lines | position, item with its SKU, configuration code (when **Settings › Quote and order pages** shows it to customers) and the customer's selections, quantity, unit price, total - then discount, delivery and payment fee as lines of their own |
| Totals | net or gross as the customer's group shows prices; one tax row per rate, naming the rate and the net amount it is charged on |
| Notes | for a business customer in another EU country (VAT number, no tax charged): the note on the tax-exempt intra-Community supply with both VAT numbers; for a delivery outside the VAT area: the note on the tax-exempt export. Paid orders say when and how they were paid; open ones how to pay. |
| Footer | store address, contact, company (owner, VAT number, register, legal venue) and bank details, page x of y, on every page |

The invoice is written in the **customer's language** (the language of the order), and dates are in the
customer's time zone.

## Good to know

- **An invoice is never made again.** Once released, the stored PDF is what the customer downloads,
  even if you change Store Information or the design later - and its issue date stays the day it was
  released, however much later it is downloaded. Invoices made before an update keep their
  old look.
- **The delivery date is the issue date.** The classic checkout records no shipping date; the invoice
  is released when the order is paid or cleared, and that day is printed as the date of delivery. If
  you deliver later and your tax office wants the real date, use **After Manual Upload** for those
  orders.
- **A customer in your own country pays VAT, VAT ID or not.** Only a delivery to a business in
  another EU country is VAT-free - and only when the EU's VIES service confirmed the customer's VAT
  ID. The invoice then prints the exemption note, both VAT IDs and the VIES consultation number with
  the date of the check. See [Set up taxes](../commerce/set-up-taxes.md#who-pays-vat).
- **"VAT ID not verified"** on an order means VIES did not answer when it was placed. Under the
  setting *When VIES cannot be reached* the order was charged VAT (the default) or left VAT-free on
  condition. Press **Check the VAT ID again** on the order before you release its invoice.
- **Credit notes** are not made by the store. Issue a cancellation or credit note in your accounting
  program. For an order of the checkout, record the refund with **Mark as refunded** and upload your credit
  note there - the customer downloads it on their order page.
  → [Refunds and credit notes](refunds-and-credit-notes.md) · For a classic order set it to *Cancelled* or
  *Refunded*.
- **The file names stay the same**: the customer downloads `Invoice_<number>.pdf` from their account.
