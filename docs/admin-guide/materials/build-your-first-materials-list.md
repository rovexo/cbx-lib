---
sidebar_position: 2
sidebar_label: Your first materials list
description: Start here - from an empty parts catalogue to a checked materials list on one product, in the order you actually have to do things, with the mistakes most people make and how to spot them.
---

# Build your first materials list

> **Audience:** store admins, production · **Scope:** getting started - one product, from nothing to a first correct list · **Last reviewed:** 2026-12-12

**What this does** — A **materials list** tells production and purchasing which **parts** a
configured product is built from, and how many of each. You write it once per product, as rows
like *four levelling feet, always* or *the steel profile, when the frame is steel*. From then on
every order of that product carries its own list - the parts for exactly what the customer
chose - on the order screen, as CSV files and as a printable production sheet. Nobody works it
out by hand from the order any more.

This article walks through a first list from start to finish. The example is the demo store's
**Workbench**: a frame in steel or aluminium, a worktop in three surfaces, two or four drawers,
three widths. Each step links to the article that covers it in depth.

## Before you start

- **The product needs its questions and answers first.** A materials list reacts to answers, so
  build the configurator before the list.
- **Know your part numbers.** Parts are matched by **part number** everywhere - in the catalogue,
  in imports, in spreadsheets. Use the numbers your ERP or your purchasing uses, exactly as
  written there.
- **Write the list down in plain words first.** One line per part: *what · how many · when*. For
  the Workbench:

  | What | How many | When |
  |---|---|---|
  | Levelling foot `LF-M10` | 4 | always |
  | Steel profile `PROF-ST-40` | 4 pieces of 850 mm | the frame is steel |
  | Aluminium profile `PROF-AL-40` | 4 pieces of 850 mm | the frame is aluminium |
  | Worktop `WT-BEECH`, `WT-RAL9005` or `WT-INOX` | 1 | depends on the surface |
  | Drawer set (body, runners, handle, 8 screws) | 4 | the four-drawer model |

  Every line of that table becomes one **row**. If you can write the table, you can build the list.

## The order of work

1. **Parts** - put the parts into the catalogue.
2. **Kits** - only if several parts always go together.
3. **Rows** - on the product: which part, how much, when.
4. **Preview** - choose answers and read the list they give.
5. **Reference configurations** - save the configurations that must stay right.
6. **Materials check** - read what the list still forgets.
7. **Ready** - switch the list on, and find it on the next order.

All screens except the product itself are under **CBX → Materials**.

## Step 1 - Add the parts

1. Go to **CBX → Materials → Parts** and click **Add**.
2. Enter the **Part number** and a **Title**. Set the **Unit** the part is counted in - `pc` for
   pieces, `m` for material sold by the metre, and so on.
3. Optional, but worth it from the start: **Pack size** (needed if a row should round up to whole
   packs), **Weight per unit** (gives the list a total weight) and **Cost per unit** (gives it a
   total cost - only super users see costs).
4. Leave **Status** at **Active**, or pick **Provisional** if the number still has to be confirmed
   by an import from your ERP. Click **Save and Close**.

Repeat for every part in your table. For the Workbench that is the foot, the two profiles, the
three worktops and the four parts of the drawer set.

![The parts catalogue](img/parts-list.jpeg)

**Many parts? Import them instead.** If your ERP can export a CSV file, add a **part source**
under **CBX → Materials → Part sources**: pick the adapter **CSV file**, enter the **File path,
folder or URL**, name the **Column with the part number** and the **Column with the title**,
save, click **Test the connection**, then **Import every part now**. Parts you typed by hand
earlier are kept and taken over by the import when the numbers match. Details, and the other
ways to connect an ERP: [Keep the parts catalogue in sync](keep-the-parts-catalogue-in-sync.md).

![A CSV part source](img/part-source-csv.jpeg)

## Step 2 - Bundle parts into a kit, if you need one

A **kit** is a named bundle of parts that always go together. The Workbench's **Drawer set** is
one drawer body, one runner pair, one handle and eight screws. Without a kit you would write four
rows with the same condition - on every product that has drawers.

1. Go to **CBX → Materials → Kits**, click **Add**, enter a **Name** and click **Save**.
2. Under **Parts in the kit**, click **Add**, pick the **Part**, enter the **Quantity per kit**,
   and save. Repeat for each part.

Skip this step if no parts of yours travel as a bundle. You can add kits later.

## Step 3 - Write the rows on the product

1. Open the product (**CBX → Products**, click the product) and open the **Materials list**
   group. It holds three lists: **Groups**, **Rows** and **Reference configurations**. A brand-new
   product has to be saved once before they appear.

   ![The Materials list group on the product](img/product-materials-group.jpeg)

2. Click **Add** above **Rows**. The form reads like your table - **Which part**, **How much**,
   **When**.

   ![A row of the materials list](img/row-fixed-part.jpeg)

3. **The simplest row - a part that is always needed.** Leave **Which part** at **A fixed part**,
   pick the **Part** (`LF-M10`), leave **How much** at **A quantity**, enter **Quantity** `4`.
   Leave **When** at **Always**. Save. That is the first line of the table done.

4. **A row that depends on an answer.** Add a row for `PROF-ST-40`. Click into **When** and build
   the condition under **Include this part if these conditions are met**: the answer in *Frame* is
   *Steel*. It is the same editor the product's rules use. Then add a second row for
   `PROF-AL-40` with the condition *Frame* is *Aluminium*.

5. **A part that is cut to length.** On both profile rows, set **How much** to **Cut to size**:
   **Number of pieces** `4`, **Length** `850`, **Dimensions are in** `mm`. The list then says
   *4 × 850 mm* for the saw and counts 3.4 m of profile for purchasing. A **Scrap allowance**
   of `5` adds five percent on top.

6. **A kit.** Add a row, set **Which part** to **A kit**, pick the **Kit** (*Drawer set*), enter
   **Quantity** `4`, and under **When** the condition *Base model* is the four-drawer model. The
   row gives one line per part of the kit: 4 bodies, 4 runner pairs, 4 handles, 32 screws. Set
   **Round the line total** to **Up to whole packs** and the 32 screws become one pack of 100 -
   if the screw has a **Pack size**.

7. **The worktops.** Three rows, one per worktop, each with its *Surface* condition.

Three things about rows that are worth knowing on day one:

- **Every row whose condition holds applies.** There is no "first match wins". Two rows with
  overlapping conditions both count - that is the most common way to get a part twice.
- **A quantity is per configured unit.** The list multiplies by the quantity the customer orders.
  Rounding happens once, on the total.
- **A quantity can come from a calculation.** Pick one under **Quantity from a calculation** (or
  **Length from a calculation** on a cut row) when the amount follows what the customer enters -
  a shelf every 400 mm of height, a rail as long as the typed width.

### Guard the either-or rows with a group

The two profile rows are alternatives: exactly one of them must apply, whatever the customer
chooses. A **group** makes the list check that for you.

1. Click **Add** above **Groups**, enter the **Title** *Frame legs*, set **This group promises**
   to **Exactly one of its rows applies**, and save.
2. Open each profile row and pick *Frame legs* under **Group**.

Do the same for the three worktop rows. From now on the preview, the check and every order tell
you when a configuration gets two frame profiles - or none.

A group can also carry a shared **When** condition, so you write it once instead of on every row.

There are more kinds of row - a grid that picks the part by one or two answers, a part number
built from the answers' SKUs. You do not need them for a first list. They are in
[Build a materials list](build-a-materials-list.md).

## Step 4 - Preview: does the list say the right thing?

1. Go to **CBX → Materials → Materials preview**, pick the product and click **Load**.
2. Choose answers the way a customer would and click **Show the materials**.

   ![The materials preview](img/preview.jpeg)

3. Read the lines against your table. Each line shows the part, the quantity **Per unit**, the
   total **Quantity**, the **Cut**, and **Why** it is there - *The row always applies*, or the
   condition that held.
4. Scroll to **Rows that do not apply**. Each one says **Why not**. A row you expected but do not
   see among the lines is listed here, with the reason.
5. Change the answers and look again. Try at least each answer of every question a condition
   uses.

The badge next to the result says **List in progress** for now. That is fine - the preview works
before the list is switched on.

## Step 5 - Save reference configurations

A **reference configuration** is a set of answers together with the list it is supposed to give.
Every time anybody changes a row, a group or a kit, all reference configurations run again and
report whether their list is still the same. That is what catches a change that fixes one
configuration and quietly breaks another.

1. In the preview, when the list for the chosen answers is correct, fill in **What this
   configuration stands for** - *Four drawers, steel, beech, 1200* - and click **Save as
   reference**.
2. Save a handful, not one: the most common order, and one for each either-or choice (steel and
   aluminium, each surface, two drawers and four).

![Reference configurations on the preview](img/references.jpeg)

The **Reference configurations** list - here and on the product - shows the **Last result** of
each one:

| Result | What it means | What to do |
|---|---|---|
| **Pass** | The list is what you saved. | Nothing. |
| **Differs** | A part was added, a part is gone or a quantity changed. **What changed** names it. | If you meant the change, click **Accept the new result**. If not, your last edit broke this configuration - fix the row. |
| **Stale** | The reference names an answer that no longer exists. | Save a new reference with the current answers and remove the old one. |
| **Error** | The list could not be worked out. | Open the preview with these answers and read the problem on the line. |

## Step 6 - Read the materials check

Go to **CBX → Materials → Materials check** and click your product. The check lists what the
preview cannot show you, because it looks at every configuration at once.

![The materials check](img/check.jpeg)

The findings you will meet first, and what they mean:

- **"No row or group mentions …"** - an answer that no row reacts to. Fine if the same parts
  apply either way (a delivery option). A gap if that answer should change the parts.
- **"… is never used by any of the reference configurations - a dead row, or a missing
  reference."** - no saved configuration exercises this row, so nothing would notice if it broke.
  Usually the fix is one more reference configuration.
- **"The product has no reference configuration."** - go back to step 5.
- **"… points at part …, which no import has confirmed yet."** - the part is still
  **Provisional**. Fine while you build; confirm the number before you rely on it.
- **"… points at part …, which is obsolete."** - the ERP stopped delivering the part. Pick its
  successor on the row.
- **"… rounds to packs, but part … has no pack size."** - enter the **Pack size** on the part.
- **"The list is still in progress, so orders of this product get no materials yet."** - that is
  step 7.

Each finding has an **Open the row** link. Work through the red ones first.

## Step 7 - Set the list ready

When the preview is right and the references pass, open the product, set **Materials list is**
to **Ready - frozen onto every order**, and save.

**This is the step people forget.** A list left at **In progress - not used on orders** looks
complete in the preview and gives every order nothing.

## What happens next

- **Every new order carries its list.** Open an order (**CBX → Orders**) and scroll to
  **Materials**: one line per part for each position, with the quantity, the cut and why the line
  is there.

  ![The Materials section of an order](img/order-materials.jpeg)

- **Hand it on from there:** **Purchasing list CSV** (every part summed over the order),
  **All lines CSV**, **Cut list CSV** (only the cut pieces) and **Production sheet PDF** (a
  printable sheet with tick boxes, no costs).
- **By email:** under **Settings → Materials lists**, choose the order status at which the shop
  manager's notification gets the CSV files attached.
- **The list is frozen with the order.** Changing rows later changes future orders only. An
  order's own list can still be corrected by hand on the order.
- **Every change is logged** under **CBX → Materials → Materials history** - who changed which
  row, when, from what to what.

More on the order screen: [Work with an order's materials](work-with-an-orders-materials.md).

## What goes wrong most often

| What you see | Why | Fix |
|---|---|---|
| An order has no materials. The section says *No materials were frozen with this order*. | The list was still **In progress** when the order was placed. | Set **Materials list is** to **Ready**. Orders placed before stay empty - the list is never added afterwards. |
| A part appears twice, or with double the quantity. | Two rows with overlapping conditions both apply. | Make the conditions exclude each other, and put the rows in a group that promises **Exactly one of its rows applies**. |
| The preview says *Group … promises exactly one of its rows, but 0 apply* (or *2 apply*). | A combination nobody wrote a row for - or two rows for the same one. | Add the missing row, or tighten the conditions. |
| A row is missing from the list. | Its condition does not hold for these answers. | Look under **Rows that do not apply** in the preview - **Why not** names the condition. |
| A line is marked with *The catalogue has no part with number …*. | A row builds a part number from answers, and no part has that number. | Add the part, or correct the SKU on the answer. |
| A line is marked with *No part is decided for …*. | A grid row has an empty cell for this answer. | Open the row and pick a part for the cell, or **No part needed**. |
| The screws are not rounded to packs. | The part has no **Pack size**. | Enter it on the part. |
| A reference configuration turns to **Differs** after an edit. | The edit changed what that configuration gets. | Read **What changed**. Accept it if intended, otherwise fix the row. |
| A part cannot be removed from the catalogue. | A row or a kit still uses it. | The message names where. **Where is a part used** on the materials check lists every use. |

A problem on a line never stops a customer from ordering. It is marked on the order instead, so
keep an eye on the materials check - its count also shows on the **Dashboard**.

## Where to go from here

- [Build a materials list](build-a-materials-list.md) - every kind of row, attributes for
  production, the configuration code.
- [Keep the parts catalogue in sync](keep-the-parts-catalogue-in-sync.md) - CSV files, drop
  folders, an ERP's API, what an import does to your parts.
- [Check a materials list](check-a-materials-list.md) - the preview and the check in depth,
  replacing a part everywhere, starting from the answers' SKUs, editing the list in a
  spreadsheet.
- [Work with an order's materials](work-with-an-orders-materials.md) - corrections, exports, the
  production sheet, handing an order to the ERP.
