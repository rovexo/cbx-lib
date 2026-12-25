---
sidebar_position: 3
sidebar_label: Add a product
description: Create the product record — titles, URL slugs, list placement, images, base price and visibility.
---

# Add a product

> **Audience:** store admins · **Scope:** the product form · **Last reviewed:** 2026-07-20

**What this does** — Creates the root record of a configurable product: what it's called, where it
appears, what it looks like, and what it costs before any options are added. Pages, questions and
answers come afterwards.

## Before you start

- Know the product's name in every active shop language, its starting price, and which product
  list(s) it should appear in.
- Have a product image ready (used on lists and the detail page).

## Steps

1. Go to **Products** and click **Add product** at the bottom of the tree (or click the copy icon
   beside an existing product for a head start).
2. Fill the **General** section:

   ![The product form: General, then the folded Media gallery and Visualization sections](./img/product-edit.webp)

   - **Title** — per language; shown everywhere the product appears.
   - **SEF Segment** — per language; the product's URL slug (e.g. `shirt-configurator`).
   - **In which product lists do you want to show this product?** — tick the catalogs that should
     carry it. A product in no list is only reachable by direct link.
   - **Product Image** — upload the main image. File fields show the current file with **Replace
     file** and a **Delete file at save** tick.
   - **Should the product be displayed?** — the master visibility switch. Keep it on **No** while
     building; flip to **Yes** to go live.
   The **View in the shop** button above the form opens the product's page in the language your
   back office is shown in, once the product is saved.
3. Optional: in **Media gallery**, add more pictures, videos or YouTube videos for the slideshow
   at the top of the product's page — see [Add a media gallery](product-media-gallery.md).
4. In **Visualization**, pick what customers see while configuring: **No visualization** or
   **Composite Image** (2D layered preview — set the **Base image** here, per-answer overlays come
   later on the answers) or **Generated image** (from CBX 4.1.0: a program draws each configuration, see
   [Show generated images and 3D models](show-generated-images.md)).
5. In **Base price**, set the starting price before any options, and the product's **tax class**.
   A parallel **Base price Recurring** section exists for subscription-style pricing — leave it
   empty unless you sell recurring.
6. Skim the display sections — each has sensible defaults you can tune later:
   - **Display in product detail page** — detail-page type, long description, detail panes on/off.
     On Magento the product page is Magento's, and detail panes are not shown there.
   - **Display in product listings** — the buy/details buttons on list tiles, reviews on/off,
     short listing description.
   - **Display in configurator** — per-product overrides for tab/button navigation, whether
     continuing is blocked while required answers are missing, and the cart button placement.
     Each can defer to the global default from **Settings**.
   - **Page layout** — where the product picture, the configuration overview and the questions
     go on the configurator page, for desktop, tablet and phone. See [Page layout](#page-layout) below.
7. **Save**.

## What happens next

The product appears in the tree — now [add its pages and questions](add-pages-and-questions.md).
Once **displayed** is on Yes, it is live in every list you ticked.

## Page layout

> Page layout comes with the next CBX 4 release. In CBX 4.0.x the product form does not have this section yet.

The **Page layout** section of the product form decides how the configurator page is arranged.
There are three parts to arrange: the **product picture**, the **configuration
overview** (the customer's choices with their prices) and the **questions**. The price bar always
stays at the bottom of the screen.

1. Open the **Page layout** section and pick an **Arrangement**:
   - **Store default** — whatever **Settings › Configurator › Configurator page layout** says. New
     products start here, and so does every product that existed before page layouts.
   - **Picture and overview left, questions right** — the standard page. On a tablet the picture goes
     across the top, with the questions and the overview side by side below it.
   - **Questions left, picture and overview right** — the same, mirrored.
   - **Picture across the top, questions and overview below** — for wide pictures.
   - **One column: picture, questions, overview** — everything stacked, at every screen size.
   - **Questions and overview, no picture** — for a product without a picture worth showing.
2. To change anything else, edit a screen size directly. The arrangement then becomes **Custom**.
   For **Desktop** (from 992 px wide) and **Tablet** (768 to 991 px):
   - tick or untick a part to show or hide it — the questions are always shown;
   - choose where it goes — **Full width, on top**, **Left column** or **Right column** — and move it
     up or down to set the order;
   - set the **Column widths** with the slider: it shows the share of each column ("Left 58 % ·
     right 42 %") and moves in steps of one twelfth, from 25 % to 75 % for the left column.

   The tablet may group the parts differently from the desktop. When two parts then share a column beside
   the third, an empty space can show between them, and a note under the tablet says so. It is only a
   note: the arrangement can be saved. To avoid the space, arrange the tablet's columns as on the desktop.

   A **Phone** always shows one column: you only choose what shows and in which order.
3. The small picture on each screen size shows the result as you go. **Save**.

Good to know:

- A part you hide at every screen size is left out of the page entirely, so it also costs nothing
  to load. Hidden on one screen size only, it is still there for the others.
- The column beside the questions stays in view while the customer scrolls through them — as long
  as it is the shorter one.
- The product advisor finds its way in every layout: when it points at a question, it switches to
  that question's page, scrolls it into view and highlights it.
- With the overview hidden on phones, the price bar's "View your configuration" link is left out too.

## Good to know

- **Lists show a "from" price for configurable products.** When a configurable product's own base
  price is 0, its card in a product list reads *from € …* — what the configuration a customer
  starts with (the preset answers) costs. Without preset answers there is nothing to price, and
  the card reads *Price on request*. Customers who may not see prices see neither. AI assistants
  get the same figure.
- **Price display extras:** **Was Price** shows a struck-through before-price; **Price Label**
  (e.g. "from") and **Custom Price Text** (e.g. "Call for quote") adjust how the price reads.
- **Custom fields** (in their own section) are free-form product attributes whose labels you
  define once in **Settings** — useful with rules, calculations and templates; ignore them until
  you need them.
- **Copying a product** copies everything — pages, questions, answers, rules, calculations — and
  re-points all internal references to the copy. It is the recommended way to build variants.
