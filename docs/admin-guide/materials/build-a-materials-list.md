---
sidebar_position: 3
sidebar_label: Build a materials list
description: Write the rows that turn a product's answers into parts - fixed parts, parts chosen by answer, part-number patterns and kits - with quantities, cuts, conditions and attributes, then set the list ready.
---

# Build a materials list

> **Audience:** store admins, production · **Scope:** one product's rows, from empty to ready · **Last reviewed:** 2026-09-22

**New to materials lists?** Start with [Build your first materials list](build-your-first-materials-list.md) - one product, from the first part to a checked list, step by step.

**What this does** — Gives a product a list of rows that say which part is needed, how much, and
when. Once the list is set **ready**, every order of the product carries its resolved materials.

## Before you start

- The parts you will name must exist in the catalogue - see
  [Keep the parts catalogue in sync](keep-the-parts-catalogue-in-sync.md). A part typed by hand
  is fine to start with; it stays **provisional** until an import confirms it.
- Have the product's questions and answers in front of you: a row's condition and a grid are
  written in their terms. If your answers carry **SKUs**, the shortcut in
  [Check a materials list](check-a-materials-list.md#seed-rows-from-the-answers-skus) makes a
  first version of the list for you.

## Steps

1. Open the product (**CBX → Products**, click the product) and scroll to the **Materials list**
   group. It shows the list's **status** (in progress or ready), its **revision** (counts up with
   every change), the **configuration code** pattern, and three lists: **Groups**, **Rows** and
   **Reference configurations**.

   ![The Materials list group on the product](img/product-materials-group.jpeg)

2. Add a row: click **Add** above **Rows**. A row reads as a sentence - *which part · how much ·
   when*:

   ![A row of the materials list](img/row-fixed-part.jpeg)

   - **Which part** - one of four kinds, below.
   - **How much** - **A quantity** (a number, or a **calculation** so the amount follows the
     configuration), or **Cut to size** (pieces × length, optionally × width, in the unit you
     choose; the consumption in the part's own unit follows - 4 pieces of 850 mm make 3.4 m).
   - **Scrap allowance** in percent, and **Round the line total** - not at all, up to a whole
     unit, or up to whole packs of the part's pack size. Rounding happens once, on the total for
     the whole order position, never per configured unit.
   - **When** - the condition, written in the same editor as a rule. Empty means always.
   - **Valid from / until** - a part changeover on a known date, without touching the condition.
   - **This part is the finished product** - tick it on the row that IS the stocked item, and
     the order says so instead of listing what is inside it.
3. Pick the kind of row:
   - **A fixed part** - pick the part; the picker searches by number and title, and with a large
     catalogue it fetches matches as you type. The common case.
   - **Chosen by answer - a grid** - pick the **question to choose by**, optionally a second
     one, and save. The form then shows a grid with one cell per answer (or per pair of answers)
     where you pick the part each one means. A cell may say **No part needed**; a cell left at
     **Not decided yet** is a gap the check reports and a problem line on an order that lands on
     it.

     ![A grid chosen by two answers](img/row-grid.jpeg)

   - **By part number pattern** - write the part number with placeholders in braces naming the
     product's questions by their internal name, such as `PRF-{frame}-{width}`. Each placeholder
     becomes the chosen answer's **SKU** (or what the customer typed, for a question without
     answers) and the part with that number is looked up. A number the catalogue does not have is
     a problem on the line - never silently nothing.
   - **A kit** - pick a kit (**CBX → Materials → Kits**). The row yields one line per part of
     the kit, each times the kit's quantity and the row's quantity. Kits are shared across
     products and carry no conditions of their own - the condition sits on the row.
   - **A run of segments** - for a length the customer types (a rail, a cable tray, a shelf
     run): say where the length comes from, the standard segment's part number and length, and
     optionally a short segment for the remainder (with its length, when it is a stock piece
     rather than one cut to size), a joiner and an end cap. The row yields as many segments as
     the run needs, a joiner between every two and a cap at each end. This is
     the shipped example of a **custom kind**: when none of the kinds above expresses how a
     row's parts follow from the configuration, your developer can add one as a small class -
     it appears on this radio with its own fields. (`customization/com_configbox_custom_bom_row_kinds.md`)
4. Put rows that share a condition into a **group**: add the group above **Groups**, write the
   condition once there, and pick the group on each row. A group can also **promise** something
   about its rows - *exactly one applies* or *at least one applies* - which the preview, the
   check and every order verify. That catches the two classic mistakes: overlapping conditions
   counting a part twice, and a combination nobody wrote a row for.
5. Give a row **attributes for production** where a part number is not enough: below the row's
   fields, add an attribute with a **name** production will see and where its **value comes
   from** - a fixed text, the chosen answer's SKU, what the customer entered, or a calculation.
   They travel with every line the row yields, into the CSV, the production sheet and the ERP.
6. Optionally give the product a **configuration code** pattern on the product itself, such as
   `WB-{frame}-{width}`, built like a part-number pattern. Every order line then carries a
   readable code. It is an attribute, never a key. To print the code under each line item of
   quotes, orders, invoices and the order mails, switch on **Settings → Materials lists → Print
   the configuration code on quotes, orders and invoices**.
7. Check the list - [Check a materials list](check-a-materials-list.md) - and set its **status**
   to **ready** on the product. Until then, orders of this product get no materials.

## What happens next

- Every order of the product freezes its own list, line by line, with the list's revision -
  see [Work with an order's materials](work-with-an-orders-materials.md).
- Every change to a row, group, grid or kit counts the revision up, is logged under
  **CBX → Materials → Materials history**, and re-runs the product's reference configurations.

## Good to know

- Rows are not first-match: **every row whose condition holds applies**. Mutually exclusive
  alternatives are what a grid, or a group promising *exactly one*, is for.
- A row's condition can only name the product's own questions and answers - like a rule. Kits
  are shared, which is why they cannot carry a condition.
- Copying a product copies its list; the copy starts **in progress** at revision 0 so it is
  never trusted on its first order. A product transfer carries the list too, matching parts by
  number on the other install.
- An answer, a question or a calculation that a row, a grid or an attribute uses cannot be
  deleted - the refusal names the row.
