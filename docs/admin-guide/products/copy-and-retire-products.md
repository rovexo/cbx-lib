---
sidebar_position: 9
sidebar_label: Copy and retire products
description: Duplicate a product to reuse its structure, and take a product offline without deleting it.
---

# Copy and retire products

> **Audience:** store admins · **Scope:** duplicating and taking down products · **Last reviewed:** 2026-12-12

**What this does** — Two housekeeping jobs. **Copy** duplicates a whole product — its pages,
questions and answers, detail panes and media gallery (with copies of its pictures and videos) — so you can build a variant without starting over. **Retire** takes a
product off the storefront without deleting it, so its past orders stay intact.

## Before you start

- **Copy** lives in the product tree: open **Products** in the CBX menu. Every product has a
  copy icon and a delete icon at the right of its row.

  ![The product tree with the copy and delete icons beside each entry](img/product-tree-actions.jpeg)

- For several products at once there is the flat **Products** list: on the **Dashboard**, click
  **Products** in the **Catalog** card. It has **Add**, **Remove** and **Copy** buttons and
  shows each product's **Title**, **Product SKU**, **Base Price**, **Base Price Recurring**,
  **Should the product be displayed?** and its product list.

  ![The Products list with Add, Remove and Copy](img/products-list-copy.jpeg)

## Copy a product

1. In the product tree, click the copy icon beside the product. (On the **Products** list: tick
   the products and click **Copy**.)
2. CBX creates a new product carrying the whole structure — every page, question and answer,
   with their prices and rules — and adds it to the tree.
3. Open the copy and rename it (and its SEF segment), adjust what differs, and place it in the
   right [product lists](manage-product-lists.md). The copy is fully independent of the original.

## Retire a product (take it offline)

1. Open the product's edit form (**Product: …**).
2. In **General**, set **Should the product be displayed?** to **No**.
3. **Save**.

The product vanishes from the storefront and its list pages immediately, but the record — and
every order ever placed for it — stays exactly as it was. Set it back to **Yes** to bring it
back.

## What happens next

A copied product is live the moment you place it in a displayed list and set it to display. A
retired product disappears from browsing and direct links, while its order history stays
readable in **Orders**.

## Good to know

- **Retire, don't delete, products that have sold.** The delete icon in the tree and **Remove**
  on the list delete the product permanently, and the tree's icon does so without asking; a
  product referenced by past orders should be retired instead, so the order records stay
  complete.
- The copy icon is on pages and questions too — the quick way to repeat a step or an input
  inside a product.
- Copy is the fast way to make a "same but different" product — a second size range, a
  seasonal variant — then prune what you don't need on the copy.
- Retiring the product doesn't touch its [detail panes](product-detail-panes.md) or
  calculations; they come back with it when you display it again.
