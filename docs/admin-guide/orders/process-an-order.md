---
sidebar_position: 2
sidebar_label: Process an order
description: Find an order, read it, change its status, and produce the invoice and manufacturing slip.
---

# Process an order

> **Audience:** back-office staff · **Scope:** one order, from arrival to shipped · **Last reviewed:** 2026-12-17

**What this does** — Walks the everyday order routine: open the order, check what was bought,
move it through its statuses (which sends the emails), and generate the paperwork.

## Before you start

- Know your store's **invoicing mode** (set in **Settings › Invoicing**): invoices generate
  automatically when the order is paid, when you release them, or only when you upload one — it
  decides which invoice actions you'll see on the order. → [Issue invoices](issue-invoices.md)

## Steps

1. Go to **Orders** (with Commerce switched on: **Legacy checkout › Orders**). Press **Orders** above
   the list to leave out quotations, saved carts and carts still in checkout. To narrow it further, click
   **Filters**, enter a **Customer**, **Date from** / **Date until** or a **Status** and press
   **Filter**. Then click the order's **Display** link.
2. Read the order:

   ![An order's detail screen](./img/order-detail.webp)

   - **Ordered Products** — each position with quantity and price. A position that has
     selections, a description or a picture carries a **Details** button: it opens a dialog with
     the product's picture, its **Product SKU** and the selections, exactly as the customer made
     them.

     ![The Details dialog of an order position: picture, SKU and selections](./img/order-line-details.webp)

   - Below the positions: the subtotal, the **delivery** method and cost, the **payment method**
     and any surcharge, and the **total including tax**. Tax notes (e.g. the reverse-charge line
     for VAT-free B2B orders) appear here too.
   - The customer's billing and delivery addresses are shown as placed — an order is a frozen
     snapshot, so later catalog or account changes never alter it. (Correct account data on the
     customer record instead; the order keeps its own copy.)
3. Drive it forward in the **Status** panel: pick the new status and click **Update**; the answer appears below
   the button. Typical
   path: **Ordered → Paid → Confirmed → Shipped** — payment providers with instant confirmation
   set *Paid* automatically; for bank transfer you set it yourself when the money arrives. Each
   change can fire the matching **notification** email to customer and shop manager.
4. Paperwork:
   - **Invoice** — depending on the invoicing mode: download the generated invoice, generate &
     release it after clearance, or upload your own PDF. Released invoices can also be emailed
     automatically (a **Settings** switch).
   - **Manufacturing Slip → Download** — the production/packing PDF for the workshop: every
     position with its full configuration, printable on demand.

## What happens next

The customer sees status progress in the emails you trigger; production works from the slip;
the order stays as the permanent record of exactly what was sold at what price.

## Good to know

- **Quotations and saved carts** live in the same list (statuses *Quotation requested*,
  *Quotation sent*, *Saved*) — the quote flow issues a quotation PDF rather than an invoice.
- **Cancelling/refunding** is a status change too — with its own notification templates.
- If an expected email didn't go out, check **Notifications**: there must be an active template
  tied to that status with "send" enabled.
- Rows with **"No customer account"** are guest checkouts mid-flow; abandoned ones are cleaned
  up automatically after the lifetime set in **Settings → Maintenance**.
