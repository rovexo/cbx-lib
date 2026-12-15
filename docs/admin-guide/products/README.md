---
sidebar_label: Products & configurator
sidebar_position: 1
description: Build configurable products — the product tree, pages, questions, answers, and the storefront experience.
---

# Products & configurator

> **Audience:** store admins · **Scope:** building what your customers configure and buy · **Last reviewed:** 2026-12-12

**TL;DR** — A configurable product is a small hierarchy: the **Product** carries pricing and
presentation, its **Pages** are the configuration steps, each page holds **Questions** (the
inputs), and choice questions offer **Answers**. You build all of it from the product tree under
**Products** — and everything you build shows up live on the storefront.

> **Platform note (Magento 2):** this system **fully applies** on Magento-hosted stores — with one
> exception: **product lists** are Magento's job (its catalog does that), and the Product Lists
> screen is hidden there. See [CBX on Magento 2](../magento2/README.md).

## Articles

1. **[How a product fits together](how-a-product-fits-together.md)** — the mental model to read
   before building anything.
2. **[Add a product](add-a-product.md)** — create the product record: titles, listings, images,
   base price, visibility.
3. **[Add pages and questions](add-pages-and-questions.md)** — the configuration steps and the
   inputs on them, including all question types.
4. **[Add answers to a question](add-answers.md)** — the choices customers pick from: prices,
   images, defaults, ordering, availability.
5. **[Set up the visual preview](set-up-the-visual-preview.md)** — 2D composite layers or a 3D
   ShapeDiver model that update with every choice.
6. **[Manage product lists](manage-product-lists.md)** — the catalogs your storefront shows.
7. **[Add product detail panes](product-detail-panes.md)** — the titled info blocks (specs, care,
   delivery) on a product's storefront detail page.
8. **[Add a media gallery](product-media-gallery.md)** — pictures, videos, YouTube videos and
   embedded players in a slideshow on the product's page.
9. **[Copy and retire products](copy-and-retire-products.md)** — duplicate a product's structure,
   and take a product offline without deleting its history.
10. **[Edit from the storefront as a manager](edit-from-the-storefront.md)** — tweak questions and
   answers inline, while looking at the live configurator.
11. **[Move products between sites](move-products-between-sites.md)** — export a product and
   everything belonging to it as a package, and import it into another CBX install: staging to
   live, or one client's site to another.

## Where everything lives

Open **Products** in the CBX menu — the product tree unfolds inside the menu and is your home
base:

![The product tree](./img/product-tree.jpeg)

- **Click a product, page or question** to open its edit form. If it has anything below it, its
  node opens too, so the next level is in front of you. The small toggle before a name opens and
  closes a node without loading the form.
- **Copy and delete** icons sit at the right of every product, page and question. Copy duplicates
  the record with everything below it. Delete acts at once, without asking — CBX refuses only when
  something else still depends on the record.
- **Add product**, **Add page** and **Add question** close each level of the tree, lined up with
  the names above them.
- **Drag** pages, questions and answers within their node to change their order.
- **Above the tree**, a dropdown narrows it to one product list (**Product list: all** shows
  everything), and **Search products** narrows it by product title as you type.

The other entry point is the storefront itself: as a logged-in manager you get edit buttons on
hover, opening the same forms in context.
