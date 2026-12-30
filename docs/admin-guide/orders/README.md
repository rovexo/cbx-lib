---
sidebar_label: Orders & daily operations
sidebar_position: 1
description: Process orders, send the right emails, manage customers and moderate reviews.
---

# Orders & daily operations

> **Audience:** store admins, back-office staff · **Scope:** running the store once customers use it · **Last reviewed:** 2026-12-12

**TL;DR** — Orders arrive as **frozen snapshots** — you don't edit their content, you move them
through a **status lifecycle** (Ordered → Paid → Confirmed → Shipped …). Status changes trigger
the **notification emails**; invoices and manufacturing slips generate from the order screen.
Alongside orders you manage **customer records** and moderate **reviews**.

> **Platform note (Magento 2):** this whole system does **not apply** on Magento-hosted stores —
> orders, customers, reviews and all emails are Magento's, and CBX keeps no order records
> there (the screens described here are hidden). See
> [CBX on Magento 2](../magento2/README.md).

## Articles

1. **[Process an order](process-an-order.md)** — find it, read it, change its status, produce
   invoice and manufacturing slip.
2. **[Issue invoices](issue-invoices.md)** — when invoices are made, numbering, payment term,
   and what the invoice PDF says.
   **[Refunds and credit notes](refunds-and-credit-notes.md)** — record a refund by order line, upload your credit
   note, what the customer sees and what the tax returns count.
   **[E-invoicing](e-invoicing.md)** — ZUGFeRD / Factur-X, XRechnung and Peppol e-invoices with every invoice.
3. **[Set up the order emails](set-up-order-emails.md)** — the status-triggered templates and
   their placeholders (stores without Commerce).
   **[Order e-mails with Commerce](send-commerce-order-emails.md)** — what a Commerce store sends about each order,
   switching the e-mails, your own texts, and Send again.
4. **[Manage customers](manage-customers.md)** — addresses, VAT numbers, group membership,
   guest accounts.
5. **[Moderate reviews](moderate-reviews.md)** — the approval queue for product reviews.
6. **[Handle quotations and saved carts](quotations-and-saved-carts.md)** — the non-purchase
   flows: Request Quote and Save Cart, and how they land in Orders.
7. **[Track payments](track-payments.md)** — what was paid, settling bank transfers, a payment that
   went wrong.
8. **[Approve orders placed by AI agents](approve-orders-placed-by-ai-agents.md)** — have orders
   from customers' AI assistants wait for your approval.
9. **[Follow the parcels of an order](follow-the-parcels-of-an-order.md)** — enter tracking numbers, see where every
   parcel is, and what customers and sales partners see.
10. **[Pack and ship](pack-and-ship.md)** — what has to go out today: packing, pick lists, packing slips, labels and
   handing over.

## The screens

- **Orders** (with Commerce switched on: **Legacy checkout › Orders**) — every order, quotation and
  saved cart of the classic checkout; **Everything**, **Quotations**, **Saved carts** and **Orders**
  above the list choose what it shows, and the **Filters** button brings up the customer search and
  the date and status filters:

  ![The Orders list of the classic checkout](./img/orders-list.webp)

- **Customers** — the customer records behind orders: billing/delivery addresses, VAT number,
  customer group, language, newsletter opt-in.
- **Reviews** — the moderation queue; new reviews arrive unpublished and go live when you
  activate them.
- **Notifications** — the status-triggered email templates (to the customer and/or the shop
  manager, with placeholders for order and customer data).

## The status lifecycle

| Status | Meaning |
|---|---|
| Not ordered / In Checkout | a cart that hasn't been submitted (yet) |
| **Ordered** | placed, awaiting payment |
| **Paid** | payment received (Incorrect amount paid flags a mismatch) |
| **Confirmed** | accepted by you |
| **Shipped** | dispatched |
| Cancelled / Refunded | terminated |
| Saved | a saved-for-later cart |
| Quotation requested / Quotation sent | the request-a-quote flow |

Each status change can fire its matching notification email — which is why you drive orders by
status instead of emailing manually.
