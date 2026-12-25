---
sidebar_position: 2
sidebar_label: Build a rule
description: The visual rule editor — drag conditions, combine with AND/OR, group with parentheses.
---

# Build a rule

> **Audience:** store admins · **Scope:** the rule editor · **Last reviewed:** 2026-12-12

**What this does** — Makes a question or answer conditional: it shows (or hides) only when the
conditions you build here are met. Customers then only ever see valid, relevant choices.

## Before you start

- Decide the sentence you want, in words: *"Show the **Engraving text** question if the answer in
  **Add engraving** is **Yes**."* If you can say it, you can build it.
- The questions/answers the rule refers to must already exist.

## Steps

1. Open the question or answer, expand its **Rule** section, and click **Change**. The rule
   editor opens and fills the window: the buttons and the rule area stay in place at the top,
   and only the conditions below them scroll.

   ![The rule editor](./img/rule-editor.webp)

2. At the top, pick the rule's meaning: **Show the question if these conditions are met** or
   **Hide the question if these conditions are met** (for an answer: **Show the answer …** /
   **Hide the answer …**) — whichever reads more naturally.
3. Find the condition under **Conditions**:
   - **Pick a question** in the list on the left to see the conditions it offers — for a choice
     question one per answer, for a value question its entered value, and its price. A product
     with more than ten questions gets a page dropdown and a **Filter by title** box above the
     list.
   - **Other conditions**, below the questions, holds **Results of calculations** (compare a
     calculation's result against a number), **Days between two dates** (when the product has a
     calendar question: pick the two dates, or today, and enter the days) and **Customer**
     (conditions on the customer's group).
4. Drag the condition into the rule area at the top. It stays where you drop it; dropped
   anywhere else, it slides back to where it came from.
5. Set each condition's **operator** by clicking it — the bold word in the condition: *is*,
   *is not*, *is below*, *is or below*, *is above*, *is or above*. Type the value to compare
   against where the condition takes one. (A hint under the rule area reminds you that the
   operator can be clicked.)
6. Combine multiple conditions by dragging in the orange **AND** / **OR** combinators from
   below the rule area. To control precedence, select conditions and click **Put in parentheses** — the
   brackets show in amber — e.g. `(Use is Indoor OR Use is Covered) AND Material is Steel`.
7. Housekeeping: **Remove selected** deletes marked pieces; **Limit condition width** compacts
   long chips for readability. Remove everything and the area shows its hint again, *Drag
   conditions from below into this area.*
8. **Save** in the editor, then save the question/answer form.

## What happens next

The rule evaluates live on every selection change. When it stops applying, the question/answer
hides or greys out — and what happens to an already-made selection is governed by the
[companion behaviors](control-what-happens-on-change.md).

## Good to know

- **Copy/paste**: the Rule section's buttons copy a whole rule between questions/answers — build
  once, reuse, adjust. **Delete** reverts to "always show".
- Rules on **answers** are how you thin out a choice list per context; rules on **questions**
  remove whole inputs.
- **Copying a product** re-points all rule references to the copy automatically — rules don't
  leak across products.
- Rules re-evaluate on every change across the product; hundreds of deep rules can slow the
  configurator — keep conditions focused.
- A rule only decides *visibility*. Requiring an answer stays with the question's **Is a
  selection mandatory?** switch; prices stay with pricing.
