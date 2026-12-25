---
sidebar_position: 5
sidebar_label: Check a materials list
description: See what a configuration gives and why, save reference configurations that catch regressions, read the materials check, find and replace a part everywhere, seed rows from SKUs, and edit the list in a spreadsheet.
---

# Check a materials list

> **Audience:** store admins, production · **Scope:** verifying a list before and after changes · **Last reviewed:** 2026-09-22

**New to materials lists?** Start with [Build your first materials list](build-your-first-materials-list.md) - one product, from the first part to a checked list, step by step.

**What this does** — Shows you what a list gives for any configuration, and keeps a set of
configurations that are re-checked after every change - so a change that fixes one configuration
and breaks another is caught here, not by production.

## Preview a configuration

1. Go to **CBX → Materials → Materials preview**, pick the product, choose the answers (or
   enter a cart position's ID to see a real one) and click **Show the materials**.
2. Read the result: every line with its part, quantity, cut and the **reason** it is there - the
   group's condition, the row's condition, the answer that picked a grid cell, the pattern that
   built the number, the calculation's result, the rounding. Below the lines: the rows that did
   **not** apply, each with the reason. Problems - a grid cell nobody decided, a pattern giving a
   number the catalogue lacks, a calculation that failed, an obsolete part - are marked on the
   line; nothing is dropped silently.

   ![The materials preview](img/preview.webp)

## Save reference configurations

1. In the preview, once the list is what it should be for that configuration, click **Save as
   reference** and give it a name a colleague will recognise - *the standard order*, *the biggest
   size*, *the one that broke last spring*.
2. Every reference configuration runs again after any change to the product's rows, groups,
   grids, kits or attributes, and reports **pass** or what **differs** - a part added, a part
   gone, a quantity changed. Read the difference; if the new result is the intended one, click
   **Accept the new result** to make it the reference.

   ![Reference configurations on the preview](img/references.webp)

## Read the materials check

**CBX → Materials → Materials check** lists every product with a list and what its check finds:
rows pointing at obsolete or unconfirmed parts, grids with undecided cells, patterns naming a
question that does not exist, answers no row mentions (fine if the same parts apply either way,
a gap otherwise), references that do not pass, rows no reference ever uses (a dead row, or a
missing reference), and lists still in progress.

![The materials check](img/check.webp)

Each finding links to the row it is about. The count on the **Dashboard** points here.

## Find where a part is used, and replace it everywhere

On the materials check, **Where is a part used** lists every row, grid cell and kit that names a
part, across all products. **Replace a part everywhere** swaps one part for another in one
audited step - every affected product gets a line in its history and its references run again.
The old part stays in the catalogue.

## Seed rows from the answers' SKUs

If your answers already carry **SKUs**, a product's check offers **Seed rows from the answers'
SKUs**: for every answer with a SKU it creates a provisional part with that number (unless the
catalogue has it) and a row *one of it, when this answer is chosen*. That turns today's flat SKU
list into a starting point to refine. It is safe to run again - what is there stays.

## Edit the list in a spreadsheet

Below a product's findings, **Export rows as CSV** downloads every row and every grid cell - the
undecided cells too, with an empty part number to fill in - with readable references: part
numbers, group titles, kit names, question and answer names. Edit the file in a spreadsheet and
import it with **Show what the file would change**: the screen lists exactly what would change -
*row 12: quantity 4 → 6*, *the cell Oak / Steel: not decided → PRF-ST-40*, *a new row* - and
**Apply these changes** does exactly that. The import never removes a row, and a file naming a
part, row, answer, group or kit that does not exist is refused as a whole.

## Good to know

- A reference configuration that names an answer which no longer exists is not refused - it is
  marked **stale** and fails its next run, so you notice.
- The **Materials history** (**CBX → Materials → Materials history**) is the change log: who
  changed which row when, with the before and after, and the revision each change produced.
- A production sheet, the check and the references all run the same resolution the order uses -
  what the preview shows is what an order gets.
