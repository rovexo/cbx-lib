---
sidebar_position: 4
sidebar_label: Price with a matrix
description: Build a two-dimensional lookup table — rows, columns, brackets, spreadsheet import and multipliers.
---

# Price with a lookup matrix

> **Audience:** store admins · **Scope:** the Matrix calculation style · **Last reviewed:** 2026-12-14

**What this does** — Turns a price table you already have — a supplier price list, a size grid, a
quantity-discount ladder — into a working price, without writing a single formula. You choose what
the **rows** and the **columns** stand for, fill in the cells, and CBX looks up the cell that
matches the customer's configuration.

Reach for a matrix whenever pricing *is* a table. Trying to express a price table as arithmetic is
where formulas turn unreadable.

## Before you start

- Read [where prices come from](where-prices-come-from.md) and
  [build a calculation](build-a-calculation.md) — a matrix is one of the three calculation styles
  and is created, saved and attached exactly like the others.
- Decide the **two inputs** that drive the price, and have the questions they come from already
  built. A matrix can use one input or two — never more.
- Have your price table to hand. If it lives in Excel, keep it open: you can import it.

## Steps

1. Go to **Calculations**, click **Add**, name the calculation, choose the **product** and pick the
   style **Matrix**.

2. **Say what the rows and columns stand for.** Over the grid (with an arrow →) and beside it (with
   an arrow ↓), each axis shows its current setting followed by a **change** link. Click **change** to open the axis picker. It
   stays open while you use it and shows what the axis is set to; click anywhere else or press
   **Esc** to close it:

   ![The axis picker, with the Questions and Calculations tabs](img/matrix-axis-picker.webp)

   - **Questions** — pick a question. This is the usual choice. The questions are listed page by
     page, in the order they have in the product. A greyed-out question cannot stand for an axis —
     a file upload or a date is nothing a table can look up; the note under the dropdown says more.
   - **Calculations** — use the *result* of another calculation of this product as the axis. Use
     this when the real driver is computed rather than entered (area, total weight, running total).
   - **Ignore this input** — collapse that axis. A matrix with one axis ignored becomes a simple
     one-dimensional lookup list.

   The axis label then tells you what CBX will read:

   | Label | What it means |
   |---|---|
   | **Entry in `<question>`** | The number the customer typed — the grid headers are numbers you fill in |
   | **Selection for `<question>`** | The answer the customer picked — the grid headers become answer drop-downs |
   | **Result of calculation `<name>`** | The value another calculation produced |
   | **Ignored** | This axis isn't used |

   You cannot mix the two within one axis — an axis is either a question, a calculation, or ignored.

   Under the label a short line says how the axis is read: *One for each answer* on an answer axis,
   or — on a number axis — what happens to a value between two rows or columns (*counts as the next
   higher one*, *the next lower one*, or *only exact values match*), following **Lookup Value** and
   **Round Values to** in step 5.

3. **Fill the grid.** Type the value into each cell. The **+** button to the right of the grid adds
   a column; the one below adds a row.

   ![The matrix grid: the row and column values in the grey header cells, a value in every cell](img/calculation-matrix.webp)

   It works like a spreadsheet:

   - **Arrow keys** move between cells (left and right once the cursor is at the edge of what you
     typed), **Enter** moves down. The row and the column of the cell you are in are highlighted.
   - **Paste** a block of cells copied from Excel, LibreOffice, Numbers or Google Sheets into any
     cell: it fills to the right and down from there, adding rows and columns as needed. Its numbers
     are read the way the import reads them (see below); a number that could be read two ways is
     outlined in amber - point at it to see how it was read, and type over it if that is wrong.
   - A big table scrolls inside its box; the header row and the first column stay in view.
   - Grey header cells are the values looked up; the other cells are the results. The currency code
     in the top-left corner is the store's base currency — what the amounts are in when the table
     gives a price.
   - An **empty** cell is hatched, so you can tell it from a 0. It is saved as 0 all the same.

   **Rearrange rows and columns** (above the grid) shows drag handles for reordering rows and
   columns, and an **×** on each header to delete it.

   **Numbers are shown and typed the way your back-office language writes them** - in German
   `1.234,5`, in English `1,234.5`. Thousands separators are optional when you type. A number that
   can only mean one thing is understood either way: a German admin typing `12.5` gets twelve and a
   half. What is saved is always the plain number (`1234.5`), so the table is the same for every
   admin, whatever their language.

4. **Or import the table from a spreadsheet.** Click **Import from spreadsheet…** above the grid. In
   the dialog, paste the cells you copied from your spreadsheet — or click **Read an Excel file…**
   and pick an `.xlsx`, `.xls` or `.csv` file (its first sheet is read).

   - The **first row** holds the column values, the **first column** the row values. On an axis
     whose question has predefined answers, write the **answer names** there (any capitalisation);
     on any other axis, numbers. An axis that is ignored has no header: then there is only one
     column (or row) of values.
   - Numbers may use a decimal **point or comma** — `1,234.50` or `1.234,50`. Which one is worked
     out from the numbers themselves, column by column: `1.234,50` or `12,5` can only be German
     notation, `1,234.50` or `12.5` only English. A number such as `1,960` could be either (one
     thousand nine hundred and sixty, or one point nine six); it is read the way the rest of its
     column — or else the rest of the import — is written. Only when nothing in the import tells is
     it read as usual in your back-office language, and then it is marked in amber with **Read as
     1960 - please check**. Currency signs are left out.
   - **Numbers use** (above the preview) shows the decimal mark the import was read with. Pick the
     other one if the preview got it wrong: every number is read again with your choice, strictly.
     An Excel file's number cells are numbers already — nothing to work out there.
   - The **preview** shows the table as it will be imported, numbers as they were read (your decimal
     mark, no thousands separator). A cell that is not a number, an answer
     name the question does not have, a value that appears twice and a row shorter than the others
     are marked in red (point at one to see why), and **Import** stays disabled until they are
     fixed.

   Importing **replaces** the whole grid, so import before hand-editing, not after.

5. **Set the lookup behaviour** under **Advanced Settings** (collapsed by default):

   ![The matrix Advanced Settings, expanded](img/matrix-advanced-settings.webp)

   | Setting | What it does |
   |---|---|
   | **Lookup Value** | What to do when the customer's value falls *between* two rows/columns — **Exact Value**, **Next higher value** (the default) or **Next lower value** |
   | **Round Values to** | Rounds the customer's value up before looking it up — `1` to whole numbers, `10` to full tens, and so on. **Only applies when Lookup Value is Exact Value** |
   | **Multiplier** | Multiplies the looked-up cell by a fixed number — the usual way to enter supplier prices and add your margin on top |
   | **Question Selection Multiplier** | Multiplies the result by the customer's entry in a question you pick — how you turn a per-unit table into a line total. Only questions the customer enters a number into can be picked; the others are greyed out |
   | **Calculated multiplier** | Same idea, but the multiplier is another calculation's result |

6. **Save**, then **attach it** — a calculation does nothing until it is used. Open the question →
   **Calculations**, or the answer → **Pricing** with **Calculated price** set to *Yes* → set it as
   the **Price Calculation** (or Recurring Price / Weight Calculation), or reference it from a rule
   or another calculation. See
   [build a calculation](build-a-calculation.md) for the attachment step in full.

7. Open the configurator and change both inputs. Watch the price step from bracket to bracket.

## How a value is looked up

For each axis, CBX takes the customer's value and finds the matching header:

- an **exact** header match always wins;
- otherwise **Lookup Value** decides which neighbour to use.

Take a width table with columns `10, 20, 30, 40, 50` and a customer who enters **25**:

| Lookup Value | Column used |
|---|---|
| Next higher value | `30` — the customer never pays less than the bracket they fall into |
| Next lower value | `20` — the customer keeps the cheaper bracket they have reached |
| Exact Value | none — unless **Round Values to** brings 25 onto a header first |

Then the same happens on the other axis, and the cell where the chosen row and column meet is the
result — multiplied by any multipliers you set.

**Values outside the table** clamp to the nearest edge: an entry below the first header uses the
first, an entry above the last uses the last. Give your table a top row that is deliberately
generous, or add a rule that stops the customer going past it.

## Recipes

**Quantity discount ladder.** Rows = the quantity question, columns = ignored (or a variant
question). Fill the rows with the discount or unit price that applies *from* that quantity onward,
and set **Lookup Value** to **Next lower value** — a customer ordering 700 keeps the 500 rate until
they reach 1000. That is exactly how the demo store's *Discount by copies* matrix works.

**Size grid.** Rows = the height question, columns = the width question, cells = the finished
price. Set **Lookup Value** to **Next higher value** so an in-between size is charged at the next
size up.

**Answer × answer grid.** Both axes are questions with predefined answers (material × finish, for
example). The headers become answer drop-downs, no numbers involved, and every combination gets its
own price.

**Supplier list with margin.** Import the supplier's spreadsheet untouched and put your markup in
**Multiplier** (`1.35` for 35%). When the supplier sends a new list, re-import and the margin
survives.

**Per-unit table.** Keep the table as a *unit* price and set **Question Selection Multiplier** to
the quantity question, rather than baking quantity into the grid.

## Good to know

- A matrix is **product-scoped**, like every calculation. Copying the product copies its matrices
  and re-points the references.
- Grey parameter cells accept numbers only, on a numeric axis. If you need text keys, drive that
  axis from a question with predefined answers instead.
- Keep tables **sorted** — the drag handles under the gear icon exist for exactly this. An
  out-of-order table still looks up correctly, but it becomes very hard for a human to check.
- Author in the **base currency** and ignore tax. Currency conversion, customer-group overrides
  and tax are applied on top of the result.
- The calculation edit form lists **where it is in use** — check that before editing a shared table.

## Troubleshooting

- **The price doesn't move.** The calculation is probably not attached yet (step 6), or the axis
  question is on a page the customer hasn't reached.
- **Every configuration gets the same price.** One axis is likely set to **Ignored**, or the
  question you picked isn't the one the customer is answering.
- **The price jumps at the wrong point.** Check **Lookup Value** — *next higher* and *next lower*
  shift every bracket boundary by one step.
- **Round Values to seems to do nothing.** It only applies with **Exact Value**; with either
  *next* mode it is ignored by design.
- **Import stays disabled.** The preview marks what it cannot read — point at a red cell. Most
  often an answer is spelled differently in the sheet than in the question, or a row has a cell
  fewer than the first row.
- **A number came in a thousand times too small (or too large).** A lone `1,690` or `1.690` could
  be read either way and the import had nothing to go on. It is marked **Read as … - please
  check** in the preview; set **Numbers use** to the right decimal mark and the whole import is read
  again. Whole numbers without a separator (`1690`) read the same either way and are never marked.
