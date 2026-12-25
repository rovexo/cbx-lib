---
sidebar_position: 2
sidebar_label: How a product fits together
description: The Product → Pages → Questions → Answers model, and where rules, calculations and the preview attach.
---

# How a product fits together

> **Audience:** store admins · **Scope:** the concepts behind every configurable product · **Last reviewed:** 2026-07-20

**What this does** — Five minutes of orientation that make every other article in this system
obvious. Read it once; skim it again whenever a form field puzzles you.

## The hierarchy

```
Product            "Shirt Configurator"
 └─ Page           step 1: "Fabric & Fit"
     └─ Question   "Which fabric?"  (radio buttons, required)
         └─ Answer "Linen"  (+ €20, picture, selected by default)
```

- **Product** — the thing being sold. Carries the base price, tax class, images, which catalogs
  it appears in, and how its detail page and configurator behave.
- **Page** — one step of the configurator. Customers move through pages with tabs and/or
  next-previous buttons; each page has a title and optional intro text.
- **Question** — one input on a page. Its **question type** decides the widget: radio buttons,
  dropdown, checkbox, clickable images, text box, multi-line text, slider, calendar, color
  picker, RAL color picker, file upload, or predefined choices with a free-text extra.
- **Answer** — one selectable choice of a question (for the choice-type questions). An answer
  belongs to exactly one question and carries its own price, image, description, availability
  and ordering.

## What attaches to the hierarchy

- **Rules** — on questions and answers. A rule decides whether that question/answer is shown,
  based on other selections or on who the customer is. This is what makes the configurator
  reshape itself as customers choose. → [Rules](../rules/README.md)
- **Calculations** — named formulas belonging to the product. Attach one to a question or answer
  and its price (or weight, or an input's min/max bound) becomes computed instead of static.
  → [Pricing & calculations](../pricing/README.md)
- **Visual preview** — per product you choose none or **Composite Image** (2D: a base image plus
  one overlay layer per selected answer), → [Set up the visual preview](set-up-the-visual-preview.md),
  or **Generated image** (from CBX 4.1.0: a program draws it, 3D too). → [Show generated images and 3D models](show-generated-images.md)
- **Detail panes** — the tabbed info blocks on the product's detail page (specs, delivery info…).
- **Product Lists** — the catalogs on your storefront; a product appears in the lists you tick on
  its form. → [Manage product lists](manage-product-lists.md)

## What the customer experiences

The storefront side of everything above: a product list → a product detail page → the
configurator, stepping through your pages with a live price summary, a live preview, questions
appearing and disappearing per your rules — then add-to-cart and checkout.

![A product list on the storefront](./img/storefront-listing.webp)

## The build workflow (and the reading order)

1. **[Create the product](add-a-product.md)** — title, list placement, base price, visibility.
2. **[Add pages, then questions](add-pages-and-questions.md)** — the steps and their inputs.
3. **[Add answers](add-answers.md)** — the choices, with prices and images.
4. **Add logic** — [rules](../rules/README.md) for show/hide behavior.
5. **Price it properly** — [calculations](../pricing/README.md) where static prices aren't enough.
6. **Merchandise** — the [visual preview](set-up-the-visual-preview.md), detail panes,
   [list placement](manage-product-lists.md), reviews.

Build a little, then look at the storefront, then build more — the configurator is live the moment
the product is displayed, and managers can even edit right from the storefront.
