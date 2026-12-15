---
sidebar_position: 6
sidebar_label: Work with an order's materials
description: Read the materials frozen with an order, correct a line, download the purchasing and cut lists, print the production sheet, and see what the parts weigh and cost.
---

# Work with an order's materials

> **Audience:** production, purchasing, back-office staff · **Scope:** the Materials section of one order · **Last reviewed:** 2026-09-22

**New to materials lists?** Start with [Build your first materials list](build-your-first-materials-list.md) - one product, from the first part to a checked list, step by step.

**What this does** — Every order of a product whose list is **ready** carries its resolved
materials, frozen at the moment the order was placed. The order screen shows them per position,
lets a planner correct them, and hands them on as CSV, as a production sheet, and in the shop
manager's order email.

## Steps

1. Open the order (**CBX → Orders**, click **Display**) and scroll to **Materials**. A Commerce order
   (**Commerce → Orders**) has the same section under its form, read-only: it shows the frozen lines,
   the totals and the purchasing list; corrections, the downloads, the production sheet and the
   hand-over to the ERP are for classic orders.

   ![The Materials section of an order](img/order-materials.jpeg)

2. Read the summary: the list **revision** the lines came from, how many lines **need
   attention**, the **materials weight** next to what the configurator itself computed for
   shipping (a big difference is worth a look; a product without a shipping weight shows no
   comparison), and - for super users - the **materials cost** and the **margin over the net
   price**, measured against what the position was sold for (all units together).
3. Per position: the product, the quantity ordered, its **configuration code**, and one line per
   part with the part number and title, the quantity in the part's unit, the cut (pieces × length
   × width) where the row was cut to size, the attributes for production, and **why** the line is
   there. A line with a problem - a part the catalogue did not have, a calculation that failed -
   is marked and keeps the problem text, so production sees it.
4. Correct what production knows better: change a quantity and click **Save** (the original
   stays visible as *was 4*), **Remove** a line (it stays, struck through, and can be restored),
   or **Add a part to this position**. Corrections are marked as such and never lost.
5. Hand it on:
   - **Purchasing list CSV** - every part summed over the whole order.
   - **All lines CSV** - every line with its position, reason, attributes and problem.
   - **Cut list CSV** - only the cut lines, with pieces and dimensions - what a cut optimiser reads.
   - **Production sheet PDF** - one table per position with tick boxes, the configuration code,
     the cuts and the attributes, and the purchasing list on its own page. Costs never appear on
     it.
   - The shop manager's notification email carries the three CSVs at the order status you choose
     in **Settings → Materials lists → Send the materials list to the shop manager at this order status**.
   - **Hand-over to the ERP** - one button per part source that can take orders (a REST source
     with a **push URL**, see [Keep the parts catalogue in sync](keep-the-parts-catalogue-in-sync.md)).
     The ERP gets one document: the order and its customer, each position with its configuration
     code and its lines carrying the ERP's own item ids, the purchasing list, and an idempotency
     key that changes only when the lines do. Every hand-over is listed below the button with its
     time, its trigger, whether the ERP took it, and the document number the ERP answered with; a
     refusal is listed with the ERP's words and can be tried again. To hand over by itself, pick
     the status in **Settings → Materials lists → Hand the materials list to the ERP at this order
     status**. A corrected list handed over again arrives as a new document under a new key.

## What happens next

- Corrections stay on this order only; the product's list is untouched. To change what future
  orders get, change the list - [Build a materials list](build-a-materials-list.md).
- A quotation freezes nothing; the materials are resolved when it becomes an order.

## Good to know

- An order placed while the product's list was still **in progress** has no materials, and the
  section says so. The list is not resolved later - it is frozen at order time on purpose, so a
  list change never alters an order production already works from.
- A problem on a line never blocks the checkout. It is marked here, and the count of orders
  needing attention shows in the summary.
