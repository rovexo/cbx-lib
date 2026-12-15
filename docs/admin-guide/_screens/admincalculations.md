---
title: Calculations
article: pricing/build-a-calculation.md
---

Named formulas belonging to a product, used wherever a number has to be worked out rather than
typed: a price that depends on entered dimensions, a weight, a quantity-dependent surcharge.

Every calculation has a **style**, and the style decides the editor you get:

- **Formula** — the visual editor: drag in question entries, other calculations, customer values
  and functions (**Round**, **Lowest value**, **Highest value**).
- **Code** — a typed expression, better for totals-based math.
- **Matrix** — a lookup table, when pricing genuinely *is* a table.

A calculation does nothing until it is attached — as a question's or answer's **Price
Calculation**, as a minimum or maximum, or referenced from a rule or another calculation.
