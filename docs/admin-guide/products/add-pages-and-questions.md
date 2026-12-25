---
sidebar_position: 4
sidebar_label: Add pages and questions
description: Create the configurator steps and the inputs on them — every question type explained.
---

# Add pages and questions

> **Audience:** store admins · **Scope:** pages and the question form · **Last reviewed:** 2026-12-21

**What this does** — Gives your product its configuration steps (**pages**) and the inputs on them
(**questions**). After this, choice questions still need [answers](add-answers.md).

## Before you start

- Sketch the flow on paper first: which steps, in which order, which inputs on each. Restructuring
  later works, but a five-minute sketch saves an hour of dragging.
- [Create the product](add-a-product.md) first.

## Add a page

1. In **Products**, click your product — its node opens — and click **Add page** below its pages
   (or click an existing page to open it).
2. Give it a **Title** per language (the step's tab label), right below it an optional
   **Content to show above questions** (intro text on the step), and keep **Active** on. **Ordering** controls the step sequence.
3. **Save**.

## Add a question

1. Click the page in the tree and then **Add question** below its questions. The question form
   opens:

   ![The question form](./img/question-edit.webp)

2. In **General**:
   - **Title** — per language; the question text customers see.
   - **Is a selection mandatory?** — Yes makes the question required; combined with the
     product/global setting, customers can be blocked from continuing while it's unanswered.
   - **How do you want to display the question?** — the question type (see the table below; the
     label's tooltip sums up the two families, picking one of your answers or the customer's own
     input). This choice decides which further sections the form shows. Choose it carefully: once the
     question is saved, the type is fixed - its rules, calculations and settings depend on it -
     and the form only offers a change to a type that reads the same kind of selection (radio
     buttons, dropdown, clickable images and checkbox among themselves; text box, multi-line text
     box and choices plus text among themselves). For any other type, create a new question.
3. Fill the type-specific settings (only the relevant ones appear — see the table).
4. **Save**. For choice-type questions, the **Predefined Answers** section is where you
   [add the answers](add-answers.md).

## The question types

| Type | Customer sees | Typical use |
|---|---|---|
| Radio buttons | one-of-N choices, all visible | short choice lists |
| Dropdown | one-of-N in a select box | long choice lists |
| Checkbox | a single on/off tick | include/exclude a feature |
| Clickable images | picture grid, single or multi select | visual choices (colors, designs) |
| Text box | a one-line input, optional unit suffix | names, dimensions, quantities |
| Multi-line text box | a larger text area | notes, engraving text |
| Slider | a draggable slider synced to a number field | dimensions within a range |
| Calendar | a date picker | delivery/booking dates |
| Color picker | a free color choice | custom colors |
| RAL color picker | the standardized RAL swatch catalog | industrial colors |
| File upload | drag-and-drop upload | customer artwork, documents |
| Choices + text field | predefined values plus a custom entry | "pick one or type your own" |
| Text with calculated values | a text whose figures change as they choose; nothing to answer | volume, area, the current weight (from CBX 4.1) |

Type-specific settings worth knowing:

- **Text-style types** (text box, slider, …): prefill a **Default Value** — what the question
  starts with in a new configuration; customers can change it; restrict input (e.g.
  integers only); set **minimum/maximum** either as static values or **calculated** by a
  calculation (so a limit can depend on other selections); show a **unit** next to the field.
- **Text box as the quantity ordered**: *Is the number entered the quantity ordered?* makes the
  entry the basket's quantity, so prices can depend on it — see
  [Prices by quantity](../pricing/quantity-based-pricing.md).
- **Slider**: the number of steps.
- **Calendar**: first day of week, and the earliest and latest date a customer may pick. Each can be a number
  of days from today, a fixed date, or the result of a calculation that returns a date - for example "at
  least the rental days after delivery". See [Ask for dates that depend on each other](ask-for-dates.md).
- **File upload**: allowed extensions, allowed file kinds, maximum size.
- **Text with calculated values** (from CBX 4.1): the text, its calculations and their units — see
  [Show calculated values](show-calculated-values.md).

## What happens next

Pages and questions appear in the configurator immediately (for a displayed product). Questions on
a page render in their **Ordering**; required ones gate navigation if blocking is enabled.

## Good to know

- **Internal Name** — an admin-only label for the question, invaluable once a product has dozens
  of questions. Enable "show internal names" in **Settings** to see them across the back office.
- The **Rule** section on this form is where conditional visibility attaches —
  [build a rule](../rules/build-a-rule.md).
- The **Calculations** section is where computed pricing attaches —
  [where prices come from](../pricing/where-prices-come-from.md).
- **Show in Overview** controls whether the question appears in the live price/selection summary
  beside the configurator.
- A question's **Image** and **Description** add help content customers see with the question.
  The description shows **As text under the heading**, **In a tooltip** or **In a modal window**
  — the last two behind an info icon next to the heading.
