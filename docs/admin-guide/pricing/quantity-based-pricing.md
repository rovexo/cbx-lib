---
sidebar_position: 8
sidebar_label: Prices by quantity
description: Lower prices for larger orders — let the customer type the quantity in the configurator, and price by it.
---

# Prices by quantity (quantity breaks)

> **Audience:** store admins · **Scope:** pricing that depends on how many the customer orders · **Last reviewed:** 2026-12-14

**What this does** — Makes the price per piece depend on how many pieces the customer orders: the
full price for 1 to 4, 6 % off from 5, 12 % off from 10. The customer types the number into the
configurator; it is the quantity in the basket, on the quote and on the order, and your calculations
read it like any other number.

## Why it needs a question

A calculation sees the configuration — what the customer chose and typed. The basket's own quantity
field is not part of it. So the quantity that should change the price has to be **a question**: a
text box for whole numbers, switched to *"Is the number entered the quantity ordered?" → Yes*. Then
the two are one number:

- What the customer types in the configurator becomes the basket's quantity.
- Changing the quantity in the basket changes the entry, and the price is worked out again for it.
- Quotes, orders and their documents keep the quantity and the price per piece it gave.

## Set it up

1. **Add the question.** On a page of the product, add a question of type **Text box**, for example
   "Number of cabinets". Under **Text box settings**:
   - **Do you want to restrict what the customer can enter?** → Yes, **An integer number**.
   - **Do you want to set a minimum value?** → Yes, a static value of **1**.
   - **Do you want to prefill the field with a default value?** → Yes, **1**.
   - **Is the number entered the quantity ordered?** → **Yes**.
   Make it required. Only one question per product can be the quantity; if there are several, the
   first one that is shown counts.
2. **Build the price by quantity.** The simplest way is a [matrix](price-with-a-matrix.md) with
   one axis:
   - **Rows** → the quantity question; leave **Columns** empty.
   - Rows **1**, **5** and **10**, with the cells **1**, **0.94** and **0.88** (the share of the
     full price that applies from that quantity).
   - **Lookup Value** → **Next lower value**: 7 cabinets use the row for 5.
3. **Use it on the price.** Open the calculation that gives the price per piece (the price table of
   the product, say) and pick the quantity matrix as its **Calculated multiplier**. Every price that
   comes from that table now follows the quantity. Instead of a multiplier, a formula can use the
   quantity matrix as well, or the quantity question's number directly.
4. **Keep prices per piece.** The basket multiplies the line's price by the quantity. A calculation
   that also multiplies by the quantity counts it twice.

## What the customer sees

The configurator shows the price per piece for the number entered, and the total for all of them;
typing 10 instead of 1 lowers the price per piece at once. In the basket the quantity field shows the
same number, and changing it there changes the price per piece as well. The demo store's *Control
cabinet Ström* works this way: its last page asks for the number of cabinets.

## Good to know

- The quantity question is a normal question: rules can hide it, and calculations, matrices and
  rules can read it. A hidden quantity question does not set the basket's quantity.
- A whole number of at least 1 is required — the configurator refuses 0, fractions and text.
- On a product without such a question nothing changes: the basket's quantity field works as before,
  and calculations do not see it.

## See also

- [Price with a matrix](price-with-a-matrix.md) — lookup modes, multipliers, spreadsheet import.
- [Build a calculation](build-a-calculation.md) — formulas.
- [Where prices come from](where-prices-come-from.md).
