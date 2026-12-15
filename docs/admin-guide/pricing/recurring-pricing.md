---
sidebar_position: 6
sidebar_label: Charge recurring (subscription) prices
description: Bill an answer or the product base price on a repeating cycle alongside the one-off price.
---

# Charge recurring (subscription) prices

> **Audience:** store admins · **Scope:** recurring (subscription) pricing on a product · **Last reviewed:** 2026-07-23

**What this does** — Recurring pricing lets a product carry a **repeating** charge — a monthly
plan, a service subscription — *alongside* its one-off price. The customer sees both a one-time
total and a recurring total, and the two are tracked separately through cart and checkout.

## Before you start

- Decide what recurs: the whole product (a subscription product with a recurring **base price**),
  or specific **answers** (an add-on billed monthly). This article uses the second, more common
  case.
- Author amounts in the **base currency**, tax-exclusive — currency, group overrides and tax
  apply on top, exactly as for one-off prices ([where prices come from](where-prices-come-from.md)).

## Steps

1. **Turn recurring pricing on for the product.** Open the product's edit form and set **Does the
   product also use recurring pricing?** to **Yes**. The product then carries its own recurring
   **base price** and a recurring **tax class** in parallel with the one-off ones, and a recurring
   price label (the interval, e.g. "monthly"). Leave the recurring base price at 0 if only add-ons
   recur.
2. **Set the recurring amount on the answer.** Open the answer and expand its **Recurring
   pricing** section — the form has it only for a product that uses recurring pricing — and enter
   the amount in **Price Recurring**:

   ![The answer's Price Recurring field](img/recurring-answer.jpeg)

   A **Was Price Recurring** shows a struck-through before-price for the recurring amount, just
   like Was Price does for the one-off one. The section has its own **Calculated recurring price**
   switch: set to *Yes*, it offers a **Recurring Price Calculation** in place of the amount -
   independently of how the one-off price is set.
3. **Save.** Here the "Add a laundry-care plan" question's answer "Monthly laundry-care plan" has
   **Price** 0 and **Price Recurring** 9.90.

## What happens next

On the storefront the answer shows its recurring amount labelled distinctly — "€ 9.90 Recurring
Price" — and the live price summary lists the recurring line **separately** from the one-off
total, so the customer sees "pay this once, then this every cycle".

## Good to know

- How much of the recurring breakdown the summary shows — overall, per question, taxes — is set
  in the **Selection overview** section of **Settings**, with its own switches for recurring
  pricing (see [tour the Settings sections](../settings/tour-the-settings-sections.md)).
- Nearly every price field has a recurring twin: base price, answer price, per-group/per-currency
  overrides. Fill only the ones that recur.
- Weight-based shipping and one-off surcharges are unaffected — recurring pricing runs alongside
  the normal price, it doesn't replace it.
