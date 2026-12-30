---
sidebar_position: 3
sidebar_label: Refunds and credit notes
description: Record a refund of a checkout order line by line, upload your own credit note for the customer, and know how the One-Stop Shop return counts it.
---

# Refunds and credit notes

> **Audience:** store admins, back-office staff · **Scope:** orders of the checkout (Commerce) · **Last reviewed:** 2026-12-21

**What this does** — When you give a customer money back - a withdrawal, a return, a goodwill refund - you record it on
the order. ConfigBox **moves no money**: you refund through your bank or payment service as usual. The order then says
it is refunded (in part or in full), the customer sees it on their order page, and the tax returns count it on the day
of the refund. Your own credit note (made in your accounting program) is uploaded to the refund and downloaded by the
customer.

## Record a refund

1. Refund the money through your bank or payment service.
2. Open the order (**Commerce › Orders**) and unfold **Mark as refunded** in **Refunds and credit notes**.
3. Tick the lines you took back and set how many pieces of each. Each line shows what that comes to with its tax and
   its share of a discount; **Refund (incl. VAT)** adds them up. Ticking every line with all its pieces is a full
   refund.
4. Set **Refunded on** (the day the money went back), a **Note** if the customer should read something, and
   **Your reference** (your credit note number, the payment service's refund ID - only you see it).
5. Leave **Tell the customer by e-mail** ticked to send them a short message about it.
6. **Save refund**. The order's head now says **Refunded in part** or **Refunded**.

An order can have several refunds - the form offers only what was not refunded yet. **Remove refund** takes one back
when it was recorded by mistake (with its credit note).

## Upload the credit note

Under each refund, drop your credit note PDF on **Credit note** or **Choose file** (PDF, up to 10 MB). It is stored in a
private folder and shown as *uploaded on ... by ... · visible to the customer*. **Replace** uploads a corrected one,
**Remove** deletes it.

## What the customer sees

On their order page: **Refunded in part** / **Refunded** next to the payment, a note with the date, the amount and what
went back (and your note), and under **Documents** the button **Credit note (PDF)**. Only the customer of the order
(and their company's colleagues who see the order) can download it.

## The tax returns

Each refund is counted on its own date. In the **One-Stop Shop return** a refund of an order from an earlier quarter is
a **correction** of that quarter in the return of the refund's quarter, with exactly the refunded net and VAT per
rate; a refund in the order's own quarter reduces that quarter's figures.
→ [VAT reports](../commerce/set-up-taxes.md)

## The sales partner's commission

For an order of a sales partner you decide in the settings whether a refund takes the partner's commission back:
**Settings**, section **Sales partners**, **Deduct commission after a refund**.
→ [When an order is refunded](../commerce/work-with-sales-partners.md#when-an-order-is-refunded)

## Good to know

- The amounts come from the order as it was placed - its prices, tax rates and discount - not from today's prices.
- A cancelled order is reversed in full by its cancellation; refunds recorded before it are not counted twice.
- Classic-checkout orders keep the old way: set them to *Refunded* and keep the credit note in your accounting program.
- Data protection: the customer's data download includes their refunds and credit notes; a deletion request keeps
  them - they are tax records.
