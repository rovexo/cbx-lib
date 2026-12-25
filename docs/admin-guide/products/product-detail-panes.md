---
sidebar_position: 8
sidebar_label: Add product detail panes
description: The titled info blocks — specs, care, delivery — shown on a product's storefront detail page.
---

# Add product detail panes

> **Audience:** store admins · **Scope:** the Product Detail Panes of one product · **Last reviewed:** 2026-12-12

**What this does** — Detail panes are the titled information blocks shown on a product's
storefront **detail page** — specifications, care instructions, delivery terms, anything a
buyer wants to read before configuring. Each pane is a heading plus rich-text content; a product
can have several.

## Before you start

- Have the [product](add-a-product.md) created.
- Write the copy for each pane, in every active language.

## Steps

1. Open the product (**Products**, click the product) and unfold its **Product Detail Panes**
   section. The list there has **Add**, **Remove** and **Copy**, a **Filters** button that
   brings up a **Filter by Heading** box, and shows each pane's **Heading** with a grip for the
   order:

   ![The Product Detail Panes section of a product](img/detail-panes-list.webp)

2. Click **Add** — the new pane belongs to this product — or click an existing pane's heading
   to edit it.
3. Fill the **Product Detail Pane** form:

   ![The detail-pane edit form](img/detail-pane-edit.webp)

   - **Heading** — per language, required; the pane's title on the storefront.
   - **Heading Icon** — optional; **Upload a file** for a small decorative symbol beside the
     heading.
   - **CSS Classes** — optional styling hooks for a web developer; leave blank otherwise.
   - **Content** — the body, per language, in a full HTML editor (headings, lists, links, tables).
4. **Save**, and drag the rows in the list into the order the panes should appear on the page.

## What happens next

The panes render on the product's detail page, below the product image and configure/buy
buttons — here, a "Care & Materials" pane on the Shirt Configurator:

![A detail pane on the storefront](img/storefront-detail-panes.webp)

## Good to know

- Panes belong to **one product**. Use **Copy** to start a new pane from an existing one — the
  copies are independent.
- Content is translatable: each active language gets its own tab in the **Content** editor, so
  the pane reads correctly in every storefront language.
- Panes are informational only — they don't affect price or configuration. For choices that
  change the product, use [pages and questions](add-pages-and-questions.md) instead.
