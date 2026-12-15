---
sidebar_position: 3
sidebar_label: Issue invoices
description: Switch invoicing on, choose when invoices are made, set the numbering and payment term, and know what the invoice PDF says.
---

# Issue invoices

> **Audience:** store admins, back-office staff · **Scope:** the invoices of orders placed in the classic checkout · **Last reviewed:** 2026-12-13

**What this does** — The store numbers and makes an invoice PDF for an order, stores it, offers it to
the customer in their account and, if you want, e-mails it. The invoice has the same A4 design as the
store's quotes and order confirmations: your letterhead and logo, the customer and details blocks,
one line per item with its configuration, the totals with the tax per rate, and your company and bank
details in the footer.

## Before you start

- **Store Information** is complete: company name, address, VAT number, commercial register, bank
  (IBAN, BIC). The invoice prints what is there and leaves out what is empty.
  → [Keep your store information current](../settings/keep-store-information-current.md)
- Orders placed through **Commerce** (company accounts, quotes and approvals) get an order
  confirmation, not an invoice from this screen - this page is about the classic checkout.

## Steps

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
| Lines | position, item with its SKU, configuration code (when **Settings › Materials lists** prints it) and the customer's selections, quantity, unit price, total - then discount, delivery and payment fee as lines of their own |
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
- **A customer in your own country with a VAT number** is not charged tax by the store either (the
  same rule as for other EU countries). That is not correct for a domestic sale, and the invoice
  prints no exemption note for it. Check such orders before you release their invoice.
- **Credit notes** are not made by the store. Issue a cancellation or credit note in your accounting
  program and set the order to *Cancelled* or *Refunded*.
- **The file names stay the same**: the customer downloads `Invoice_<number>.pdf` from their account.
