---
description: "The product detail page and the reviews for designers: gallery, title, price, Configure and Buy as shown, facts, description, detail panes, the reviews, the review form and how to extend them, states, phone layout and the settings that change them."
---

# Product page and reviews

The product page introduces one product: pictures and videos, what it is, its price, and the way
into the configurator or straight to the cart. Its reviews are the last section of the page.
US-1.2, US-1.3, US-8.1, US-8.2.

| | |
|---|---|
| **Views** | `product` (with `productmedia` for the gallery and `productdetailpanes` for the tabs), `reviews`, `reviewform` |
| **Reached from** | A card's title, picture or **View** on the [product list](product-list.md#interactions), a link or menu item. The product list's rating line leads to the reviews at its end. |
| **Leads to** | The [configurator](configurator.md) ("Configure %s"), the [cart](cart.md) ("Buy as shown" or "Buy"), the [product list](product-list.md) (breadcrumb): see [How it connects](#how-it-connects) |
| **Exists when** | The product has a detail page (**What kind of product detail page do you want to use?**). Not on Magento. |
| **Look** | Product page: storefront design (`storefront.css`, `product.css`, `productmedia.css`). Reviews: storefront design (`reviews.css`). |
| **Templates** | `views/product/tmpl/default.php` (the page; a product's **Template** field names another file), `notfound.php` (HTTP 410); `views/productmedia/tmpl/default.php` (gallery, passed in as `$this->productMedia`); `views/productdetailpanes/tmpl/tabs.php` (tabs, `$this->productDetailPanes`); `views/reviews/tmpl/` (`default`, `summary`, `list`, `review`, `thanks`) and `views/reviewform/tmpl/` (`default`, `rating`, `field`), see [Customize the reviews](#customize-the-reviews) |
| **Root element** | `div.cb-content.kenedo-view.view-product` > `.cb-breadcrumb`, `.cb-product-hero` (`.cb-product-media`, `.cb-product-info` with `.cb-product-title`, `.cb-product-price`, `.cb-product-actions`), `.cb-product-facts`, `.cb-product-description`, `.cb-product-panes`; gallery `.view-productmedia [data-cb-gallery]` (`.cb-gallery-*`); reviews `.view-reviews` > `section#reviews.cb-reviews` (`.cb-reviews-summary`, `.review-list` > `.cb-review`), form `.view-reviewform` |
| **Styles** | Product page: `assets/css/storefront.css` (tokens, components), `productmedia.css`, `product.css`; reviews and review form: `reviews.css` |
| **Scripts** | Once: `configbox/productmedia::initGalleries` (event `cbGallerySlideChange`), `configbox/stickytop::init`, `configbox/cart::initLinkTasks` (Buy); reviews `configbox/reviews::initReviewsPage`, form `configbox/reviews::initReviewForm`; each time one comes to the page: `initReviewsPageEach`, `initReviewFormEach`. Conversion events: `data-cb-tracking` on the wrapper, read by `configbox/tracking` ([Conversion tracking](../com_configbox_conversion_tracking.md)) |
| **Requests** | Page: `option=com_configbox&view=product&prod_id=<id>`; Buy: `controller=cart&task=addProductToCart&prod_id=<id>` (POST form, sent by XHR); reviews: `view=reviews&product_id=<id>`; new review: `controller=reviews&task=storeReview` (POST form, sent by XHR): 200, or 404, 422 with `validationIssues`, 429, 500 when the review could not be stored |
| **Data** | `$this->product` (the product record from `ConfigboxCacheHelper::getProduct()`), `$this->price`, `$this->facts`, the gallery and the tabs as ready HTML; the reviews section as ready HTML (`$this->reviews`; in the section's own view, `ConfigboxViewReviews`, `$this->reviews` are the records of `ConfigboxModelReviews`). See [Data](#data) |
| **Texts** | `PRODUCT_PAGE_*` (`PRODUCT_PAGE_BUY`, `PRODUCT_PAGE_BUY_AS_SHOWN`, `PRODUCT_PAGE_QUOTE`, `PRODUCT_PAGE_QUOTE_AS_SHOWN`, `PRODUCT_PAGE_BREADCRUMB`), `PRODUCT_GALLERY_*` (the gallery, in `language/en-GB/frontend.ini`), `PRICES_ON_REQUEST_NOTE`, `REVIEW_*` and `REVIEWS_*` (the reviews); all with their English wording in [Default texts](texts/product-page.md), except the rating line's `REVIEW_STARS_TEXT` ("%s out of 5 stars"), `1 review` and `COUNT_REVIEWS` ("%s reviews"); override in `language_overrides/<tag>/overrides.ini` |

## Questions for this screen

Ask these after the [nine questions](../com_configbox_storefront_design.md#1-questions-to-ask-before-designing-a-screen)
about the store. If nobody answers, use the defaults in brackets.

1. Does the product have a configurator? *(yes: **Configure** is the main button; without one it is **Buy**,
   where the visitor may buy)*
2. Is **Buy as shown** offered beside Configure? It takes four things: **Show buy button on product list
   page** (it counts for this page too), **Offer to buy it as shown, without configuring**, preset
   answers that make a complete configuration, and, with Commerce on, a visitor who may order or request
   quotes (a guest: what the default customer group may). *(yes)*
3. What is in the **Media gallery**: how many pictures, videos, YouTube or embeds? *(three pictures)*
4. What stands as the price: a figure, "from …" (a configurable product whose base price is 0), a
   **Custom Price Text**, a was-price, a recurring price? *(a "from" price)*
5. Is there a **Product SKU** and a **Dispatch Time**? *(the article number only)*
6. Is there a long description, and are there **detail panes** (tabs)? *(a long description, no tabs)*
7. Does the website around it draw the breadcrumb? On Joomla it does. *(yes)*
8. Are **reviews** turned on, and does the sentence on how they are checked say what the store does? *(no)*

The wording of this screen, text by text: [Default texts](texts/product-page.md).

## What it looks like

Pictures of the next CBX 4 release, taken in a demo store before it was final, in light and dark (the docs show the one that matches your reading theme). They show one variant each; the text below covers the others.

![The product page on a wide screen: gallery with arrows, counter and thumbnails on the left; title, "Write the first review", lead, from-price with "net", Configure Conference table and Buy as shown, and the article number on the right; the advisor's round button bottom right.](img/product-page-1440.webp)

*The product page · wide screen, 1440 px*

![The product page on a phone: the gallery with thumbnails first, then title, "Write the first review", lead, price and the full-width buttons; the back-to-top and advisor buttons at the right edge.](img/product-page-390.webp)

*The product page · phone, 390 px wide*

## What is on it

1. **Breadcrumb** (`cb-breadcrumb`): list / product. On **WordPress** the page draws it, where the
   product is in a product list that has a page of its own. On **Joomla** it never does: the website's
   own breadcrumb gets the product instead. (On Magento this page does not exist.)
2. **Gallery** on the left (`cb-gallery`): slides of pictures, videos, YouTube or embeds, led by
   the product's own picture; previous and next, a counter "1 / n", "Show large", and thumbnails.
   "Show large" opens a dialog (full screen on small screens).
3. **Information** on the right: the title (`cb-product-title`, 2.25 to 3.25rem with the width), the
   lead text, the price (`cb-price-xl`, 2.125rem) with "net" or "incl. tax", the actions, and the facts (`dl`):
   "Article number" and "Dispatch time" ("1 day" / "%s days").
4. **Actions**: **Configure %s** (primary, large, with an arrow) and **Buy as shown** (outline), or
   **Buy** for a product without configurator. Somebody who may ask for quotes but not order (a sales partner
   without "May place orders", a group without checkout) reads **Ask for a quote as shown** / **Ask for a quote**
   (`$this->buyLeadsToQuote`, the configurator's answer from `ConfigboxBuyingOptions::forConfigurator()`): the
   product goes into the cart all the same, whose exit is "Request a quote".
5. **Description**: the long description, where `{linkbuy}` links become buy buttons.
6. **Detail panes** as tabs.
7. **Reviews**, where the product shows them: stars, average and number under the title, and [the
   section](#the-reviews) at the end of the page.

## Interactions

What each control on the product page does. Nothing here reloads the page except leaving it; the
gallery works in place.

| Control | What happens | Feedback | Afterwards | Phone |
|---|---|---|---|---|
| The breadcrumb's list link | Loads the product list | Normal link | [Product list](product-list.md) | Same |
| Previous / next arrows (read as "Previous slide", "Next slide") | Moves the gallery one slide on | The counter "2 / n" and the current thumbnail (`aria-current`) follow; the viewport announces the new slide politely | A video left behind is paused; a loaded embed is unloaded | Below 576px the arrows sit further in |
| A thumbnail ("Go to slide %s") | Shows that slide | As the arrows | The thumbnails are one tab stop; ← and → on a thumbnail move on from that one, the focus along | Thumbnails at least 4.5rem wide below 576px |
| ← → Home End | With the focus anywhere in the gallery (not in a video's own controls): previous, next, first, last slide | As the arrows | As the arrows | Same |
| Swipe | The browser's own scroll-snap; the gallery follows where the row comes to rest | As the arrows | As the arrows | The usual way on a touch screen |
| **Show large** (icon button, only on a picture's slide) or a click on the picture | Opens the large view: a dialog with the picture, its caption, a counter, arrows and, with several pictures, a row of small ones | The page behind is covered | The focus goes to the dialog's close button ("Close the large view"). ← and → step through the pictures, and the gallery behind follows. Esc, the close button or a click outside close it; the focus returns to the control that opened it. | Full screen below 768px |
| **Play video** / **Show** (YouTube or an embed) | Loads the player in place; the other site is contacted only now | Beforehand the button itself says "Loads content from %s" | The player takes the focus | Same |
| **Configure %s** | Loads the configurator on the product's first page | Normal link | [Configurator](configurator.md) | Full width below 576px |
| **Buy as shown** / **Buy**, and Buy buttons in the description (`{linkbuy}`) | Puts the product in the cart without leaving the page first, then loads the next page | The button is busy (`.is-busy`, `aria-disabled`) until the next page is there; it cannot add twice | The [cart](cart.md). If the product still needs an answer: the [configurator](configurator.md) on the page of the first missing question, with the host's message "Before finishing the configuration you have to make a choice for these required questions:" and their names. A refusal shows in a browser alert and the button is given back. | Full width below 576px |
| A detail pane's tab | Shows that pane in place (Bootstrap tabs) | The tab is marked selected | Arrow keys move between the tabs (Bootstrap) | Same |

Coming back to the page with the browser's Back button after Buy gives the busy button back. The
gallery plays nothing by itself, and with *reduce motion* set it does not scroll smoothly.

## How it connects

| Direction | Screen | When |
|---|---|---|
| From | [Product list](product-list.md#interactions), a card's title or picture, or **View** | The product has a detail page (**What kind of product detail page do you want to use?**) |
| From | A link or menu item (`view=product&prod_id=`) | Always |
| To | [Configurator](configurator.md) | **Configure %s** (`configurable`); a `{linkconfigure}` link in the description; **Buy** when a required answer is missing |
| To | [Cart](cart.md) | **Buy as shown** (the product offers it and its preset configuration is complete), **Buy** (`simple`), `{linkbuy}` buttons in the description |
| To | [Product list](product-list.md) | The breadcrumb, where the page shows its own (not on Joomla, where the host's breadcrumb carries the product) |

<!-- FLOWS: generated by docs/internal/tools/storefront_flows.py -->
**In these flows:** [From product to order, by Commerce mode](flows.md#from-product-to-order-by-commerce-mode) · [Prices: shown, on request or hidden](flows.md#prices-shown-on-request-or-hidden)
<!-- /FLOWS -->

## Variants

| Variant | When | What changes |
|---|---|---|
| `prices-*` | [Price state](../../functional/com_configbox_storefront_screens.md#12-price-state-shown-on-request-or-hidden) | The price with "net" (B2B) or "incl. tax" (B2C); with prices on request the note instead, with prices hidden nothing ([how the note looks](#sizes-and-pictures)). `{productprice}` placeholders in the description are emptied while prices are not shown. |
| Price texts, while prices are shown | The product has a **Custom Price Text**; or a price of 0 | The custom text in place of the figure; or "from %s" for a configurable product, else "Price on request". That last text belongs to one product and is not the price state's note. |
| `configurable` / `simple` | The product has configurator pages or not | **Configure** with the product's name, and **Buy as shown** where it is offered; or **Buy**, where the visitor may buy; else no button |
| `buy-as-shown` | **Show buy button on product list page** and **Offer to buy it as shown, without configuring** are on, the preset answers make a complete configuration, and the visitor can do something with it | The outline button. With Commerce on, the visitor must be allowed to order the product or ask for a quote (a guest: what the default customer group may); with prices on request or hidden it stays while quotes can be requested, and the shopper asks for one from the cart. With Commerce off the price state does not count. |
| `facts` | **Product SKU** set, **Dispatch Time** above 0 | Fact lines |
| `detail-panes` | **Show product detail panes in product pages** and at least one pane | Tabs |
| `gallery` | A product picture or media items | The slideshow; with one slide there are no arrows and thumbnails to move through |
| `placeholder` | No picture and no media, and the store has a **Default Product Image** (it has one from the start) | [The placeholder](#sizes-and-pictures) as the only slide |
| `no-media` | No picture and no media, and the store removed its **Default Product Image** | One column of at most 40rem, no gallery |
| Own template | **Theme for product detail page** | The product's own template |
| `product-finder` | **Enable the product finder on product list and product pages** (AI licence) | The floating [advisor button](configurator.md#the-product-advisor) |

## States and messages

| State | What the shopper sees |
|---|---|
| `product-not-found` | "Product not found." |
| Embeds | A click-to-load placeholder, "Play video" (YouTube) or "Show", with "Loads content from %s" |
| Video fallback | "Download the video" |
| Buy failed | A browser alert |
| Gallery | Only the current slide is visible to screen readers; the viewport announces changes politely |

## Phone and tablet

- **From 992px** two columns (about 14 : 10); the information column stays in view under the
  host's header while scrolling, at most 32.5rem wide.
- **Below 992px** one column, gallery first.
- **Below 576px** tighter padding, full-width buttons, arrows move inward, thumbnails at least 4.5rem.
- The gallery's ratio is the product's **Gallery picture shape** (4:3 by default; 3:2, 16:9, 1:1), set as the class
  `cb-gallery--ratio-<shape>` that sets `--cb-gallery-ratio`. A template can still set the token itself; a shape of
  your own is a choice added to the products model's `gallery_ratio` property plus a `.cb-gallery--ratio-<shape>`
  rule in `custom.css`.

## Sizes and pictures

| Part | Size |
|---|---|
| The page | No width of its own: it fills the website's content column ([the website around it](../com_configbox_storefront_design.md#the-website-around-the-storefront)). A `--cb-radius-panel` frame on `--cb-ground`, 2rem inside, 1rem on a phone |
| Columns, from 992px | 14 : 10 with 4rem between; the information column at most 32.5rem |
| Sticky information column | Stops 1rem below the website's pinned header, whose height is measured (`--cb-host-header-height`). A template can set the distance itself with `--cb-sticky-top`. With no pinned header: 1rem from the top |
| Description and detail panes | At most 50rem |
| Buttons | 3.5rem high; they share a row where both fit, else one under the other |
| Large view | 1140px wide from a 1200px screen, 800px from 992px, 500px from 768px, full screen below. The picture area and the small pictures together are 72 % of the screen's height, at most 52rem |

**The "prices on request" note** takes the price's place but does not look like a price: a `cb-notice` box on
`--cb-surface`, in the text font, 0.9375rem, muted and in italics.

**Pictures.** In the gallery and the thumbnails a picture **fills** the frame (4:3 unless the product's **Gallery
picture shape** says otherwise) and is cropped to it
(`object-fit: cover`), so keep the product in the middle with some room around it. The large view
shows the **whole** picture, whatever its shape. 1600 × 1200 pixels or more look sharp in both. Product
photos with a plain or transparent background suit both colour schemes best: the frame behind them is
`--cb-surface`.

**The placeholder** (**Default Product Image**) is a line drawing of a closed box in grey-blue (`#8590A0`)
on a light tint of the same colour, 4:3, with a transparent background, so it works in light and
dark. A store can upload its own.

## The reviews

The last section of the product page, `#reviews`. Without a product page of its own (and from a link to `view=reviews`) the
same section is a page by itself, with "Reviews of %s" as its heading.

1. **Summary** (`cb-reviews-summary`), beside the reviews on a wide screen: the average as a number and stars, the number of
   reviews, five bars with how many gave each rating, **Write a review**, and the sentence that says how reviews are checked
   (`REVIEWS_CHECK_NOTE`: change it to what your store really does).
2. **Reviews** (`review-list`): stars, date, the text as written (with its language), the name. Newest first, three at once.
3. **Form** (`wrapper-review-form`): five stars, text, name, **Send review** and **Cancel**. It opens above the reviews.

| Variant | When |
|---|---|
| No section, no rating line | **Enable Reviews** of the product, else **Reviews for Products**, is off |
| "No reviews yet" with **Write the first review** | No approved review |
| **Show all %s reviews** | More than three |
| Average without bars | Fewer than five ratings |
| No average | No approved review has a rating |

### Interactions

| Control | What happens | Feedback | Afterwards | Phone |
|---|---|---|---|---|
| The number of reviews under the title | Goes to the section | Its heading takes the focus, below the host's header | Reading | Same |
| **Write a review** | Opens the form (`#write-review` in the address does the same) | `aria-expanded`; the focus goes into the form | Writing | Same |
| The stars in the form | Radio buttons: click, tap or the arrow keys | The stars fill, the word beside them follows | | Same |
| **Send review** | Checks the fields, then sends without leaving the page | Each refused field says why, the first one takes the focus; the button is busy while it sends | "Thank you for your review" where the form was. It shows once the store approves it. | Same |
| **Cancel** | Closes the form | The focus goes to **Write a review** in the section | What was typed stays | Same |
| **Show all %s reviews** / **Show fewer reviews** | Shows all, or three again | The label swaps; `aria-expanded` | | Same |

Without JavaScript the link opens the form, and sending it loads the page again, with the thanks or with the messages and what
was typed. A visitor who sends too many (five an hour from one address) is asked to wait.

### Customize the reviews

**Parts.** Each template can be overridden alone (`templates/reviews/<part>.php`, `templates/reviewform/<part>.php` in the
customization folder). What a part needs is on `$this`.

| Part | What it prints | Needs |
|---|---|---|
| `reviews/default` | The section and the order of its parts | `isPartOfProductPage`, `product`, `reviews`, `canAddReview`, `formIsOpen`, `formHtml`, `checkNote` |
| `reviews/summary` | The card with average, bars and button, or the invitation | `reviews`, `average`, `count`, `bars`, `canAddReview`, `urlForm`, `checkNote` |
| `reviews/list` | The list and its **Show all** button | `reviews`, `count`, `countVisibleReviewsInitial`; sets `$this->review` for each `review` |
| `reviews/review` | One review | `$this->review`: the fields of the model, `wrapperClass`, `ownFields`, `languageLabel` (the review's language in the visitor's words, `''` for the visitor's own) |
| `reviews/thanks` | What stands there after sending | nothing |
| `reviewform/default` | The form | `productId`, `formAction`, `ownFields` and the typed values |
| `reviewform/rating` | The stars to choose from | `ratingWords`, `rating` |
| `reviewform/field` | One field of your own | `$this->field`: `name`, `label`, `hint`, `value`, `isRequired`, `maxLength`, `control`, `choices`, `property` |

The line under the product's name is `$this->ratingLine`, the section `$this->reviews` in `product/default.php`.

**Order and languages.** `ConfigboxViewReviews::sortByLanguage()` puts the reviews in the visitor's language
first and the others after them, each group newest first, and names the others' language
(`.cb-review-language`, a quiet badge beside the date). Average, number and bars count every review. A view
class of the store's own can override `sortByLanguage()` (for instance to show only the visitor's language) or
`getLanguageLabel()`.

**Fields of your own.** Add them to the model in `model_property_customization/reviews.php`, as in
[Extending the stock models](../com_configbox_extending_stock_models.md), with a table of your own whose columns may be NULL. They
are in the back office at once. Two settings bring them to the storefront, and without them a field stays in the back office:

| Setting | Effect |
|---|---|
| `'askInReviewForm' => true` | The form asks for it; it is checked (`required`, the choices, the length), stored and named in the notification mail. A visitor cannot fill any other field. |
| `'showInReview' => true` | Shows with each review that has a value, as `.cb-review-fields` |

```php
function customPropertyDefinitionsReviews() {
	return array(
		'used_for' => array(
			'name' => 'used_for',
			'label' => KText::_('REVIEW_USED_FOR', 'What do you use it for?'),
			'type' => 'string',
			'required' => 1,
			'positionForm' => 410,
			'askInReviewForm' => true,
			'showInReview' => true,
			'storeExternally' => true,
			'foreignTableName' => '#__mystore_review_fields',
			'foreignTableAlias' => 'mystore_review_fields',
			'foreignTableKey' => 'review_id',
		),
	);
}
```

The form knows text (`string`), long text (`'options' => 'USE_TEXTAREA'`), choices (`dropdown`; searchable above ten) and yes or
no (`boolean`). For another control override `reviewform/field`. Files cannot be sent with a review. A required field the form does not
ask for keeps nobody from sending a review; the back office asks for it when it saves the review.

**Events in PHP** ([how to listen](../com_configbox_events_and_observers.md)):

| Event | Arguments | For |
|---|---|---|
| `onConfigboxBeforeStoreReview` | `(&$review, &$problems)` | Change the review, or refuse it (the limit of reviews per hour is checked after it): `$problems['comment'] = 'Your message'` shows at that field |
| `onConfigboxAfterStoreReview` | `($review)` | React to a stored review, which waits for approval. `$review->id` is set. |
| `onConfigboxReviewNotification` | `(&$mail, $review)` | Change `recipient`, `senderEmail`, `senderName`, `subject` or `body` of the mail to the store; an empty `recipient` sends none |

As for every record, storing one fires `onAfterStoreRecord` with `'reviews'` (a visitor's review too) and the approval in the list of
reviews `onAfterPublishRecord`.

**Events in JavaScript**, native and bubbling, so `document.addEventListener()` hears them also for a section that comes later:

| Event | Target | `detail` |
|---|---|---|
| `cbReviewFormToggle` | `.view-reviews` | `isOpen` |
| `cbReviewSent` | `.cb-review-form` | `productId` |

**Classes and data attributes to rely on.** `configbox/reviews` finds its elements by `.view-reviews`,
`.trigger-show-review-form`, `.wrapper-review-form` (`.is-open`), `.cb-review-form`, `.cb-form-field` with `.cb-error-text`,
`.trigger-cancel-review`, `.cb-review-form-problem`, `.review-list`, `.trigger-toggle-all-reviews`, `.cb-review-sent`, `.cb-review-thanks`,
the form's `[name="productId"]`, the rating line's `.cb-rating-link` and `.cb-reviews-title`, and the review's `wrapperClass`: keep them in an override. For
styles and scripts of your own there are also `data-review-id` on a review and `data-review-field` on a field of yours. A required
field has `data-required` and its message in `data-message-missing`; what is wrong stands in the line with the id `<field id>_error`
(`configbox/fielderrors`, as in the customer form).

**Styles.** The stars have the colour `--cb-rating`; the rest follows the tokens of
[the design guide](../com_configbox_storefront_design.md).

**What cannot be changed this way.** The rating is always one to five whole stars: average, bars and search engines' data count on
it. The star itself and the rating line, in the product list too, are drawn by `ConfigboxRatingsHelper`, without a template; a store replaces the class with
its own in `system_overrides/`.

## Data

What the templates have to show, where it comes from, and its shape. Every template reads from
`$this`, the view object; each view class declares its properties with doc comments, so these files
are the list of what a template can use: `views/product/view.html.php`,
`views/productmedia/view.html.php`, `views/productdetailpanes/view.html.php`,
`views/reviews/view.html.php` and `views/reviewform/view.html.php`.

### Data: the product page

| On `$this` | What it holds | Comes from | Shape |
|---|---|---|---|
| `product` | The product: title, descriptions, picture, SKU, dispatch time, its switches. `description` and `longdescription` already hold the HTML to print: placeholders such as `{linkbuy}` and `{productprice}` replaced, content plugins run | `ConfigboxModelProduct::getProduct()`, which is `ConfigboxCacheHelper::getProduct()` | The `product` record (`generated/records/read/product.php`, `ConfigboxRecordProduct`) plus what `ConfigboxCacheHelper::augmentProduct()` adds: prices and tax rates, `isConfigurable`, `firstPageId`, `prod_image_href`, `priceLabel`. `classes/datahelpers/ConfigboxProductData.php` lists the keys by hand |
| `price`, `priceNote` | What stands where the price would be; "net" or "incl. tax" after it | `ConfigboxStorefrontCatalogHelper::getPriceDisplay()`, `ConfigboxPrices::showNetPrices()` | An array with `visible`, `figure`, `format`, `text`, `was`, `amount`, `recurring`, `recurringWas`, `recurringLabel` (described in that method's doc comment); a string |
| `facts` | The facts beside the buttons: article number, dispatch time | the view class (`getFacts()`), from the product's `sku` and `dispatch_time` | Plain arrays with `label` and `value` |
| `productMedia` | The gallery, ready HTML | `ConfigboxViewProductmedia` (its data below) | String |
| `productDetailPanes`, `showProductDetailPanes` | The tabs, ready HTML, and whether there are any | `ConfigboxViewProductdetailpanes` (its data below) | String; boolean |
| `urlList`, `listTitle`, `showBreadcrumb` | The breadcrumb: the product list the product is in and its title; whether the page draws it (not where the host keeps the trail) | `ConfigboxStorefrontCatalogHelper::getBreadcrumbListId()`, `ConfigboxModelLists::getRecord()` | Strings; boolean |
| `urlConfiguratorPage`, `urlAddOrConfigure`, `urlAddToCart`, `urlBuy`, `urlReviews` | The addresses of Configure, Buy and the reviews; `urlBuy` is `''` where the product is not bought as shown | the view class (`KLink::getRoute()`) | Strings |
| `showPricing`, `showPricesOnRequest`, `useGaEnhancedTracking` | Whether prices show, whether "Prices on request" stands in their place, GA e-commerce | `ConfigboxConfiguratorApiHelper`, settings | Booleans |
| `structuredData`, `params` | The JSON-LD (when the store puts it on the product page); the host page's parameters | `ConfigboxModelProduct::getStructuredData()`; the host | JSON string; `KStorage` |

The gallery's view, `ConfigboxViewProductmedia`, has `$this->product`, `$this->slides` (from
`ConfigboxProductMediaHelper::getSlides()`: the product's picture first, then its media items; plain
arrays with `id`, `type`, `src`, `poster`, `mime`, `youtubeId`, `embedUrl`, `title`, `alt`), `galleryId`,
`imageCount`, `hasImages` and `galleryCssClasses` (`cb-gallery`, `cb-gallery--single`, `cb-gallery--ratio-<shape>`). The media items are `product-media` records from
`ConfigboxModelProductMedia` (`generated/records/read/product-media.php`), read by
`ConfigboxProductMediaHelper::getItems()`; a slide copies only the keys above from its record. The tabs' view,
`ConfigboxViewProductdetailpanes`, has `$this->productDetailPanes`: the product's panes from
`ConfigboxCacheHelper::getProductDetailPanes()`, which are `product-detail-pane` records from
`ConfigboxModelProductDetailPanes::getRecords()` (`generated/records/read/product-detail-pane.php`)
plus `usesHeadingIcon` and `headingIconSrc`; and `parentView` (`productPage` here).

### Data: the reviews and the review form

| View | On `$this` | What it holds | Comes from | Shape |
|---|---|---|---|---|
| `reviews` | `reviews` | The product's approved reviews, newest first | `ConfigboxModelReviews::getReviews()`, through `getRecords()` | `review` records (`generated/records/read/review.php`) with a store's own fields, plus `wrapperClass` and `ownFields` (what shows of the store's fields: `name`, `label`, `value`) |
| `reviews` | `average`, `count`, `bars` | The average (`null` without a rating), the number of reviews, and per number of stars how many gave it (from five ratings on) | the view class, from the reviews | Float or null; int; arrays with `stars`, `count`, `percent` |
| `reviews` | `product` | The product the reviews are about | `ConfigboxModelProduct::getProduct()` | As on the product page |
| `reviews` | `formHtml`, `formIsOpen`, `countVisibleReviewsInitial`, `canAddReview`, `urlForm`, `checkNote` | The review form, ready HTML, and whether it is open; how many reviews show before **Show all** (3); whether a review can be added; the address that opens the form; the sentence on how reviews are checked | `ConfigboxViewReviewform`; the view class | Strings; int; booleans |
| `reviewform` | `product`, `productId` | The product the review is for | `ConfigboxModelProduct::getProduct()` | As on the product page; int |
| `reviewform` | `name`, `comment`, `rating`, `wasRefused` | What stands in the form: the customer's billing first and last name, and what was typed when the server refused it without JavaScript | `ConfigboxUserHelper::getUser()`; the request | Strings; int; boolean |
| `reviewform` | `ownFields` | A store's own fields to ask for | `ConfigboxModelReviews::getReviewFormProperties()` | Objects, see [Customize the reviews](#customize-the-reviews) |

The product, its media items, its panes and the reviews are property-driven models (each model
defines its properties, see [KenedoModel](../../technical/com_configbox_kenedo_model.md)), so their
shape is generated ([Type generation](../../technical/com_configbox_type_generation.md)); the API
schemas are in `generated/schemas/read/` (`product.json`, `product-media.json`,
`product-detail-pane.json`, `review.json`). Records can carry fields a store added through
`model_property_customization/`: they appear in `getRecord()` and `getRecords()`, so in
`$this->product`, the panes and the media records (`ConfigboxProductMediaHelper::getItems()`, not the
slides) and the reviews, and, once the store re-runs
`configbox:generate-types`, in its generated shapes. The product as the
Commerce API and webhooks give it: [`product` payload](../../technical/reference/webhooks/payload-product.md).
The same product as a customer's AI agent reads it:
[`cbx_shop_get_product`](../../technical/reference/storefront-mcp/cbx_shop_get_product.md).

To give a template more to show, override the view class or the model as
[Controllers & models](../com_configbox_overriding_controllers_and_models.md) describes, and read the
added value from `$this` in your template override.

## Technical details

Where a coding agent looks:

- Change the markup: [Overriding views and templates](../com_configbox_overriding_views_and_templates.md), with the templates in the table above (`product`, `productmedia`, `productdetailpanes`, `reviews`, `reviewform`); a product's **Theme for product detail page** picks another file.
- Restyle: [the design guide](../com_configbox_storefront_design.md) for tokens and component classes, [Assets and AMD](../com_configbox_assets_and_amd.md) for `custom.css`.
- Add behaviour: [Assets and AMD](../com_configbox_assets_and_amd.md) for your own modules, `cbViewInjected` and the gallery's `cbGallerySlideChange` (`detail.index`); server-side reactions, such as `onConfigBoxAddToCart` after Buy, in [Events and observers](../com_configbox_events_and_observers.md).
- Change a text: [Language overrides](../com_configbox_language_overrides.md), with the keys above and `PRODUCT_GALLERY_*` for the gallery.
- Change what a request does: [Overriding controllers and models](../com_configbox_overriding_controllers_and_models.md) (controller `cart` for Buy, `reviews` for storing a review).
- What the screen is for: [US-1.2 and US-1.3](../../functional/com_configbox_user_stories.md#epic-1--browse--discover), the reviews [US-8.1 and US-8.2](../../functional/com_configbox_user_stories.md#epic-8--reviews); what decides its variants: [price state](../../functional/com_configbox_storefront_screens.md#12-price-state-shown-on-request-or-hidden) and [the screens](../../functional/com_configbox_storefront_screens.md#4-the-screens).

- Three places to change the gallery, smallest first: `--cb-gallery-ratio` on `.cb-gallery` (default `4 / 3`); move `<?php echo $this->productMedia; ?>` in an override of `product/default.php`; override `productmedia/default.php`, keeping `data-cb-gallery` and the `.cb-gallery-*` classes the module looks for (see *The product page slideshow* in the template guide).
- The detail panes view gets its template from the product's `product_detail_panes_method`; the only shipped one is `tabs` (Bootstrap `.nav-tabs` / `.tab-content`).
- Configure links carry `.link-configure`, Buy buttons `.link-buy` (`.trigger-ga-track-add-to-cart`). Buy is matched by the form action `task=addProductToCart`, not by class.
- The reviews: [Customize the reviews](#customize-the-reviews) has the parts, fields, events and hook classes.

The override paths per platform are in [Overriding views and templates](../com_configbox_overriding_views_and_templates.md); scripts in [Assets and AMD](../com_configbox_assets_and_amd.md).

## Settings that change it

| Setting | Where | Effect |
|---|---|---|
| **What kind of product detail page do you want to use?** | Product | Whether the page exists |
| **Show buy button on product list page** | Product | Buy and Buy as shown, on this page too |
| **Offer to buy it as shown, without configuring** | Product | Buy as shown |
| **Custom Price Text** | Product | A text in place of the price |
| **Media gallery** | Product | Gallery items |
| **Gallery picture shape** | Product › Media gallery | The gallery's and the thumbnails' frame: 4:3, 3:2, 16:9 or 1:1 |
| **Description on product detail page** | Product | The long description |
| **Show product detail panes in product pages**, panes | Product | Tabs |
| **Theme for product detail page** | Product | Its own template |
| **Product SKU**, **Dispatch Time** | Product | Facts |
| **Show Prices** | Product › price overview | Price |
| **Enable Reviews**, **Reviews for Products** | Product, Settings › Reviews | Rating line and reviews |
| **Review notification email address** | Settings › Reviews | Who is told about a new review |
| `rate_limit_review` (system variable) | Database | Reviews an hour from one address, five as delivered |
| **Default Product Image** | Settings | Picture fallback |

## Easy to overlook

- The page heading is the product name; so is the browser tab's title.
- Long product names: the title is `cb-title-xl` and wraps; "Configure %s" carries the name too.
- Flow: [From product to order](flows.md#from-product-to-order-by-commerce-mode).
