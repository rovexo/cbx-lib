---
sidebar_position: 8.5
sidebar_label: Add a media gallery
description: Pictures, videos, YouTube videos and embedded pages in a slideshow on a product's page.
---

# Add a media gallery to a product

> **Audience:** store admins · **Scope:** the Media gallery of one product · **Last reviewed:** 2026-12-12

**What this does** — The media gallery turns the picture at the top of a product's page into a
slideshow. The product's own picture stays first; after it come the items you add here: more
pictures, video files, YouTube videos and embedded pages (Vimeo and similar). Visitors move
through them with arrows, small pictures underneath, the keyboard or a swipe, and can open a large
view. Nothing plays by itself, and a video stops when the visitor moves on.

## Before you start

- Have the [product](add-a-product.md) created. The gallery shows on the product's **page**, so the
  product needs a page: in the product, under **Product Page**, choose the built-in product page.
- Prepare the files: pictures as JPG, PNG, GIF or WebP; videos as MP4 or WebM (60 MB at most —
  for anything longer, YouTube or Vimeo is the better home).
- For a YouTube video, copy its address from the browser or the **Share** button. Any form works.

## Steps

1. Open the product (**Products**, click the product) and unfold its **Media gallery** section.
   The list shows each item with a preview, its title, its type and whether it is shown:

   ![The Media gallery section of a product](img/product-media-list.webp)

2. Click **Add**, or click an item's title to change it.
3. Choose the **Type**, then fill what that type needs:

   - **Picture** — upload the file under **File**.
   - **Video file** — upload the file; optionally a **Still picture** shown before it plays.
   - **YouTube video** — paste the address into **YouTube video**. On saving, CBX keeps only the
     video's id and fetches its still picture, so your page shows it without contacting YouTube.
   - **Embedded page, e.g. Vimeo** — paste the player's address into **Address of the page to
     embed** (it must start with `https://`) and, ideally, upload a **Still picture**.

   ![A YouTube item in the gallery](img/product-media-item-youtube.webp)

4. Give the item a **Title** (shown under the slide) and a **Description for people who cannot see
   it** (read out by screen readers). Both are per language; without a description the title is
   used.
5. **Save**. Drag the rows in the list by their grip to set the order of the slideshow. Switch
   **Show in the slideshow** off to take an item out without deleting it.

## What happens next

The product's page shows the slideshow, with the product's details beside it on a wide screen and
underneath it on a phone:

![The slideshow on the product page](img/storefront-product-gallery.webp)

YouTube videos and embedded pages show their still picture with a play button. Only when the
visitor presses it is the video loaded — until then, the page has not contacted YouTube or the
other site at all:

![A YouTube video waiting to be played](img/storefront-gallery-youtube.webp)

(The still in these screenshots is from *Big Buck Bunny*, © Blender Foundation, CC BY 3.0.)

## Good to know

- **Copy, move, delete.** Copying a product copies its gallery, with copies of the files. A
  [transfer package](move-products-between-sites.md) carries the gallery and its files. Deleting a
  product deletes its gallery and the files.
- **Search engines and AI assistants** see the gallery too: the product's structured data lists all
  its pictures, and the AI tools that read your catalogue get every item with its address.
- **YouTube privacy.** Videos play through YouTube's privacy-enhanced address
  (`youtube-nocookie.com`), and only after a click.
- **Embedded pages** run in a restricted frame: they can play and go fullscreen, but cannot take
  over your page.
- **Without a gallery** the product page looks as before: just the product's picture.
