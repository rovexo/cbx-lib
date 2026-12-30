# Product media gallery

> **Audience:** developers · **Scope:** the product page slideshow, its data and what agents get · **Last reviewed:** 2026-12-12

A product's page shows a slideshow: the product's own picture first, then the items of its media
gallery — pictures, video files, YouTube videos and embedded pages. The same items are offered to
agents (with absolute URLs) and to search engines (the JSON-LD `image` list).

Admin guide: [Add a media gallery](../admin-guide/products/product-media-gallery.md).

## Data

Table `#__cbx_product_media` (old name `#__configbox_product_media`) (migration `3.8.64`), one row per item, model
`ConfigboxModelProductMedia`, entity `product-media` (catalog area, writable over REST and MCP).

| Column | |
|---|---|
| `product_id` | FK to the product, `ON DELETE CASCADE` |
| `media_type` | `image` · `video` · `youtube` · `embed` |
| `file` | uploaded picture or video, `data/store/public/product_media/` (`<id>-<serial>.<ext>`) |
| `poster` | still picture, `data/store/public/product_media_posters/` — uploaded, or fetched for YouTube |
| `youtube_id` | the 11-character id; `prepareForStorage` reduces any YouTube URL form to it |
| `embed_url` | https only, no credentials, at most 1000 characters |
| `published`, `ordering` | ordering is grouped by product |

Title and alt text are translatable (`cbx_strings` (old name `configbox_strings`) types **140** and **141**).

Validation (`validateData`) refuses an item that cannot be shown: a picture or video without a file,
a file of the other kind, a YouTube value that yields no id, an embed address that is not https.

On save of a YouTube item without an uploaded still, `afterStore` fetches
`https://i.ytimg.com/vi/<id>/hqdefault.jpg` through `ConfigboxImageFetchHelper` (SSRF-guarded) and
stores it as `<id>-youtube-<ytid>.jpg`. A failed fetch is logged and the item is stored without a
still — the storefront then shows a plain play button. So the storefront never asks YouTube for
anything before the visitor presses play.

### Product-wide operations

The products model has a `product_media` childentries property (group **Media gallery**, after
General), so copy, transfer export/import and the cascading delete walk the media without extra
code. The cascade lists them as level `media` (`ConfigboxProductDeleteHelper::LEVEL_KEYS`).

Two fixes in the Kenedo file property came with it, both general:

- **Copy** wrote the new file name with `INSERT … ON DUPLICATE KEY UPDATE`; MySQL checks the INSERT
  half for defaults, so any childentries table with a NOT NULL parent key could not copy a record
  that had a file. It is an UPDATE now (the base row already exists), like `updateFilenameBaseTable`.
- **Import on the same site** (the "import trap"): the importer stores a row with the package's file
  name, which is the original's name, and the file property unlinked "the previous file" — the
  original's. `KenedoProperty::isFileNameUsedByAnotherRecord()` now keeps a file another row still
  names (file and image properties).

## Rendering

`ConfigboxViewProductmedia` renders the gallery for one product:

```php
$html = KenedoView::getView('ConfigboxViewProductmedia')->setProduct($product)->getViewOutput();
```

`views/product` does exactly that and puts it in a two-column hero (`.cb-product-hero`: gallery left,
title/short description/price/buttons/facts right, the right column sticky; one column below 992 px). Slides come from
`ConfigboxProductMediaHelper::getSlides($product)`: the product's own picture, then the published
items. The store's "no picture" placeholder is only used when the product has neither its own
picture nor gallery items.

Markup and behaviour (`assets/javascript/productmedia.js`, module `configbox/productmedia`, no library):

- A CSS scroll-snap strip: swiping and trackpads are native scrolling; the module follows the scroll.
- ARIA slideshow pattern: `aria-roledescription` on the region and slides, slides labelled "N of M",
  hidden slides `aria-hidden` + `inert`, small pictures with `aria-current`, previous/next with
  `aria-disabled` at the ends, a polite live region.
- Keyboard: ArrowLeft/Right, Home/End (not inside a `<video>` or form field); focus follows along the
  small pictures. The small pictures are one tab stop (roving tabindex: the current one has
  `tabindex="0"`, the others `-1`); on a small picture the arrow keys move on from that one, not from the
  current slide.
- Large view (pictures only): a Bootstrap dialog in the storefront's dialog skin, copied from the
  `<template id="…-dialog">` the view renders. The enlarge button (hidden on video and embed slides)
  or a click on the picture opens it; its arrows and ArrowLeft/Right move through the pictures and the
  slideshow behind follows; Escape closes it and the focus returns to the opener. On opening the focus
  is on the dialog's close button (not on the dialog itself). The picture area keeps one size for
  every picture, on the dialog's own paper colour (the room beside a picture of another shape is no box
  of its own), with the caption on its lower left; the picture shows at its own shape, as large as the
  area allows (not enlarged past its size), with rounded corners (`--cb-radius-popover`), so a picture's
  own light ground is not a hard rectangle on the dark paper; a spinner stands behind a picture that is
  still loading. With several pictures a row of small ones follows (buttons labelled "Show picture N of
  M", the current one `aria-current` and the row's tab stop; ArrowLeft/Right on one of them moves on
  from that one and takes the focus along), and the dialog ends one body padding (24 px) under them.
  Below 768 px the dialog is full screen, the stage takes the slideshow's ratio and sits right under the
  title, its small pictures under it.
- No autoplay. The first picture loads eagerly with `fetchpriority="high"`, the rest lazily (and the
  neighbours of the current slide are warmed). A fixed aspect ratio (`--cb-gallery-ratio`, default
  4/3) prevents layout shift. `prefers-reduced-motion` turns smooth scrolling off.
- Leaving a slide stops it: `<video>` is paused; YouTube gets the IFrame API command
  `{"event":"command","func":"pauseVideo"}` by `postMessage` (the player is loaded with
  `enablejsapi=1`; the API script itself is not loaded); an embed's iframe is removed.
- YouTube and embeds are click-to-load: a button with the still and "Loads content from <host>".
  YouTube plays from `www.youtube-nocookie.com`. Embeds run in
  `sandbox="allow-scripts allow-same-origin allow-presentation allow-popups"`.

Events: the gallery root dispatches `cbGallerySlideChange` (`detail: {index}`, bubbling) on each
change, and exposes its controller as `root.cbGallery` (`go(i)`, `setExpanded(bool)`).

## Agents and search engines

- `ConfigboxProductMediaHelper::getMedia($productId, $languageTag = '')` — the published gallery items
  as `{type, url, embedUrl, youtubeId, thumbnailUrl, title, alt}` with absolute URLs. For YouTube,
  `url` is the watch URL and `embedUrl` the nocookie player. The product's own picture is not in it —
  that is the product's image URL already.
- `ConfigboxProductMediaHelper::getImageUrls($product)` — the product picture plus the gallery
  pictures, absolute; the product's JSON-LD `image` becomes this list when it has more than one entry
  (`ConfigboxModelProduct::getStructuredData`; the ratings are added on the product page only, which shows them).
- The shared product builder's long form, `ConfigboxStorefrontCatalogHelper::getProductDetails()`, carries
  it as `product.media` (`type, url, embedUrl, youtubeId, title, alt, thumbnail`, absolute, at most 20) —
  that is what the storefront MCP tool `cbx_shop_get_product` and the chat advisor's
  `get_product_details` answer with. One source: the runtime `getStructure` itself does not add it.
- The entity API and MCP read/write `product-media` like any catalog entity. Pictures and video
  files are uploads and go through the admin form.

## Platforms

The gallery belongs to CBX's own product page, so the products-model property is limited to Joomla,
WordPress and standalone (like the product picture). Magento renders its own product page and
gallery; there it is not offered.

## Tests

`tests/specs/backend/product-media-admin.spec.ts` (authoring, refusals, list previews, ordering,
copy, same-site import, cascade) and `tests/specs/frontend/product-media-gallery.spec.ts` (ARIA,
buttons, small pictures, keyboard, swipe, large view, video pause, YouTube click-to-load and pause,
embed unload, phone layout, `getMedia()` and JSON-LD).
