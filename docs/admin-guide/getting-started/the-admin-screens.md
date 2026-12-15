---
sidebar_position: 5
sidebar_label: Work the list and edit screens
description: The shared conventions of every CBX screen — lists, edit forms, translatable fields, publish switches.
---

# Work the list and edit screens

> **Audience:** store admins · **Scope:** the screen conventions shared across all of CBX · **Last reviewed:** 2026-12-12

**What this does** — Teaches you the two screen types that make up nearly all of CBX. Learn
them once and every other article gets shorter: "open the record, change the field, save."

## List screens

Open any menu entry and you get a list. Lists also sit inside forms — the **Currencies** list
shown here is part of **Settings**, a question's answers are a list inside the question form —
and they work the same way there:

![A typical list screen — Currencies](./img/list-example.jpeg)

- **Open a record** by clicking its title link (here: *Euro*).
- **Add** creates a new record; **Remove** deletes the ones you've ticked. Tick the box in the
  header row to select everything on the page.
- **Active** — the green check in a row toggles the record live/not live directly from the list.
  Inactive records stay in place but stop appearing on the storefront.
- **Sort** by clicking a column heading (where offered).
- **Set the order by hand** in lists that have a column of grip icons: drag a row by its grip to
  move it — that is the order customers see on the storefront. Dragging works while the list is
  sorted by that set order. Sorted by another column, the grip in the heading is dimmed; click it
  to sort by the set order again.
- **Filters** — every list has a **Filters** button beside its other buttons. The search boxes
  and filter dropdowns stay folded away until you click it, and each list remembers whether you
  left them open. While a filter is narrowing the list, the button is marked and that filter stays
  on screen — so a list that looks short always shows why.

  ![A list with its filters opened by the Filters button](./img/list-filters.jpeg)

- **The ID column** shows a number only where the ID itself is the link that opens the record.
  Everywhere else, point at the record's link: the tooltip reads *ID 12*.
- **The Rule column** (questions and answers) shows a small icon for every record that has a
  rule; point at it to read the rule. The eye beside an icon shows that rule's text in the row;
  the eye in the column heading shows all of them (**Show all rules**) and switches back
  (**Show rules as icons**). Rows without a rule stay empty.

- **Narrow windows:** less important columns drop out of a list rather than squeezing it. A cell
  whose record has nothing chosen reads **None**.
- Some lists have extra action buttons for their domain — here **Make Default** and **Make Base**
  act on the ticked currency. They always act on your current selection.
- **Copy** (on lists that offer it, e.g. products) duplicates the ticked records with everything
  attached — the fastest way to create similar things.

## Edit forms

Opening or adding a record shows the edit form:

![A typical edit form — a currency](./img/edit-example.jpeg)

- The buttons sit at the top right: **Save** (stay on the form), **Save and Close** (back to the
  list), **Cancel** (discard). **Help** opens the notes for the screen you are on. Nothing is
  stored until you save.
- **Required fields** are marked with a `*`. Saving with one empty highlights it.
- **Yes/No choices** show both answers side by side — exactly one is active.
- **Every field sits in a section.** Short forms have a single **General** section; long forms
  (products, questions, the Settings screen) have many. Click a section heading to open or close
  it. If you don't see a field an article mentions, its section is probably folded shut.
- **Lists inside a form** — a question's answers, a product list's products — have their own
  **Add** / **Remove** buttons and **Filters** button, and open their records in a dialog over
  the form.

## Translatable fields and languages

Fields your customers see (titles, descriptions, labels) exist **once per active shop language**,
side by side — in the screenshot above: **Title - English** and **Title - German**. Fill each
language; what a customer sees follows the language they browse in. Which languages appear here is
set by the **Active Languages** in **Settings** — adding a language there adds a column to every
translatable field in the store.

## Good to know

- **Deleting is guarded.** CBX blocks deleting records that other things still depend on
  (e.g. an answer referenced by a rule) and tells you what's in the way — deactivate instead if
  you just want something off the storefront.
- **Inactive ≠ deleted.** Unpublishing a product, page, question or answer hides it from customers
  but keeps everything (including its role in old orders) intact.
- Numeric fields follow your shop's decimal convention — enter prices the way the form shows them.
