---
sidebar_position: 3
sidebar_label: Build a calculation
description: The drag-and-drop Formula editor — and when to reach for the Code or Matrix style instead.
---

# Build a calculation

> **Audience:** store admins · **Scope:** creating a calculation and attaching it · **Last reviewed:** 2026-12-12

**What this does** — Creates a named formula that turns the customer's current selections into a
number, and wires it into a price (or weight, or an input bound). Example built below: an area
price — *entry in Width × entry in Height × 0.20*.

## Before you start

- Read [where prices come from](where-prices-come-from.md) so the calculation lands in the right
  place.
- The questions the formula reads must exist.

## Steps

1. Go to **Calculations**, click **Add**, name the calculation (you'll pick it by this name
   later), choose the **product** it belongs to and the style **Formula** (a new calculation starts
   as a formula; choose **Matrix** or **Code** for the other kinds).
2. Build the expression in the editor:

   ![The formula editor with an area-price formula](./img/calculation-formula.webp)

   - Drag terms from **Calculation Terms** into the **Calculation** area above it. The
     arithmetic chips (**+ − * /**, in orange) and a **Number** chip (type its value, e.g.
     `0.20`) sit at the top of the terms; the rest you find through the list on the left:
     - **Pick a question** to see its terms: its **Entry** (what the customer
       entered/selected), its **price**, or its custom fields. Each question term has a small
       **"or …"** box — the fallback value used while the question has no entry yet; set it
       (usually `0` or `1`) so the price never shows blank. A question a calculation cannot
       read says so: *A calculation can't use this question - it has no values to calculate
       with.*
     - **Other terms**, below the questions, holds the rest:
       - **Regarding Question** — see below.
       - **Calculations** — the result of another calculation of this product; this is how you
         compose small readable pieces instead of one monster formula.
       - **Customer** — values from the customer's group, for segment-dependent math.
       - **Functions** — **Round**, **Lowest value**, **Highest value**, **Days between**,
         **Date plus days**, **Today** (and any store-specific extras): each parameter is a slot you drop further terms into.
   - A term stays where you drop it; dropped anywhere else, it slides back to where it came
     from.
   - Arrange chips left-to-right; normal arithmetic precedence applies, and **Put in
     parentheses** groups selected chips — the brackets show in amber. **Remove selected**
     deletes; **Limit term width** compacts long chips. Remove the last term and the area shows
     its hint again, *Drag a term from below into this area*.
   - The **Calculation** area stays in view while you scroll through the terms. Opened in a
     dialog — from a question or an answer — the calculation fills the window, and only its
     content scrolls.
3. **Save**.
4. Attach it — nothing happens until you do:
   - Open the question → **Calculations** section, or the answer → **Pricing** section with
     **Calculated price** set to *Yes* → pick the calculation as its **Price Calculation** (or
     Recurring Price / Weight Calculation; on an answer those sit in its **Recurring pricing**
     section, behind its own **Calculated recurring price** switch, and its **Weight** section), or
   - use it as a **Calculated Minimum/Maximum Value** on a numeric question, or
   - use it as the earliest or latest date of a calendar question (set the limit to *calculated*).
     It has to return a date: build it with **Date plus days**, not as a number of days
     ([example](../products/ask-for-dates.md)), or
   - reference it from a [rule](../rules/build-a-rule.md) ("Results of calculations") or from
     another calculation.

   ![The whole question form, with the Calculations section's price and weight assignments highlighted](./img/attach-calculation.webp)

5. Check it live: open the configurator, change the inputs, watch the price move.

## The special "Regarding Question" term

Under **Other terms**, **Regarding Question** means "whatever question this calculation is
attached to". A calculation built with it (e.g. `Entry in Regarding Question × 2.5`) can be
attached to many questions at once and always reads *its own* question — one formula instead of
ten near-copies.

## When Formula isn't the right style

- **Code** — a typed expression, faster for totals-based math ("12% of the running total") and
  for formulas easier typed than dragged: bind questions to placeholders `A`–`D` and write
  `A * B / 1000000 * 65`. Keywords give access to totals, question entries/prices and other
  calculations. → **[Write a code expression](write-a-code-expression.md)**
- **Matrix** — a lookup table when pricing *is* a table: choose what keys the **rows** and
  **columns** (a question's value or a calculation's result), fill the grid (or import an Excel
  file), and pick the matching mode — exact value, or round up/down to the **next bracket**.
  Multipliers can scale the looked-up cell by a quantity question or another calculation.
  → **[Price with a matrix](price-with-a-matrix.md)**

All three styles attach identically (step 4) and can reference each other.

## Good to know

- **Compose, don't inflate**: several small named calculations referencing each other stay
  debuggable; one giant formula doesn't.
- Calculations recompute on **every selection change** — very deep chains can slow the
  configurator.
- The calculation edit form lists **where it is in use** — check before changing shared pieces.
- Copying a product copies its calculations and re-points every reference automatically.
- Author in the **base currency**; never bake tax or currency conversion into a formula.
