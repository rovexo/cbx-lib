---
description: "The product list for designers: product cards, category tabs, sorting, the featured product, Show more, price states, the product finder, every state and message, the phone layout, and the settings that change it."
---

# Product list

A grid of product cards for one list (a category): the shopper browses, filters, sorts and opens a
product. US-1.1, US-1.4.

| | |
|---|---|
| **View** | `productlist` (templates `default`, `notfound`; a list can name its own template in its **Template** field) |
| **Reached from** | A menu item or link to the list; **Continue Shopping** and **Add another product** in the [cart](cart.md#interactions); the list link in the [product page](product-page.md#what-is-on-it)'s breadcrumb |
| **Leads to** | The [product page](product-page.md), the [configurator](configurator.md), the [cart](cart.md) (Buy), the [reviews](product-page.md#the-reviews) on the product page, the [product advisor](configurator.md#the-product-advisor) as product finder: see [How it connects](#how-it-connects) |
| **Exists when** | Always, except on Magento, which shows its own catalog |
| **Look** | Storefront design: `storefront.css` components, layout in `productlist.css` |
| **Templates** | `views/productlist/tmpl/default.php` (the page), `filter.php` (the row of tabs), `notfound.php` (list missing, sent with HTTP 410); view class `views/productlist/view.html.php`. A list's **Template** field names another file in `templates/productlist/`. |
| **Root element** | `div.cb-content.kenedo-view.view-productlist[data-cb-plist]`; parts `.cb-plist-head`, `.cb-plist-filter` (`.cb-chips`, the tabs), `.cb-plist-featured`, `.cb-plist-grid` > `.cb-plist-item` > `article.cb-product-card`, `.cb-plist-more`; swapped regions carry `data-cb-plist-region` |
| **Styles** | `assets/css/storefront.css` (tokens and `cb-*` components), `assets/css/productlist.css`; `chatadvisor.css` when the product finder is on |
| **Scripts** | Once: `configbox/productlist::initListPage` (`assets/javascript/productlist.js`), `configbox/cart::initLinkTasks` (Buy); each: `configbox/chatadvisor::initPanel` (finder on). Conversion events: `data-cb-tracking` on the wrapper, read by `configbox/tracking` ([Conversion tracking](../com_configbox_conversion_tracking.md)) |
| **Requests** | Page: the list's address (`view=productlist&list_id=<id>` through `KLink::getRoute()`; see [its address](#its-address)), with `cb_sort`, `cb_show`; sort and Show more refetch the page with `output_mode=view_only`, a tab fetches the other list's whole page; Buy: `controller=cart&task=addProductToCart&prod_id=<id>` (POST form, sent by XHR) |
| **Data** | `$this->productList` (the list's record, from `ConfigboxModelLists`), `$this->products` and `$this->shownProducts` (product records from `ConfigboxCacheHelper::getProduct()`), with per-product arrays for the price, teaser, rating and addresses. See [Data](#data) |
| **Texts** | `PRODUCTLIST_*` keys (e.g. `PRODUCTLIST_SORT_BY`) and `PRICES_ON_REQUEST_NOTE`. The English of the `PRODUCTLIST_*` keys is the default in the template, not in `language/en-GB/frontend.ini`; the other languages' `frontend.ini` carry them. The rating line uses English text as the key ("Write a review", "1 review") and `COUNT_REVIEWS`. Override in `language_overrides/<tag>/overrides.ini` |

## Questions for this screen

Ask these after the [nine questions](../com_configbox_storefront_design.md#1-questions-to-ask-before-designing-a-screen)
about the store. If nobody answers, use the defaults in brackets.

1. Do the products have a configurator, or are some bought as they are? *(configurable: **Configure**)*
2. Does the store offer **Buy** beside Configure, and do those products' preset answers make a complete
   configuration? With Commerce on, may the visitor order or request quotes (a guest: the default customer
   group)? *(yes: both buttons)*
3. Where does a card lead: to a product page, or straight to the configurator? *(product page)*
4. Is there a **Featured product**, and does the list have an introduction? *(neither)*
5. How many products, and can they be filtered by chips? *(more than 12, so **Show more** shows; chips)*
6. Are **reviews** turned on? *(no)*
7. Is the **product finder** (AI chat) turned on? *(no)*
8. Do products have a **Custom Price Text**, a was-price, or a base price of 0 ("from …")? *(a plain price)*

The wording of this screen, text by text: [Default texts](texts/product-list.md).

## What it looks like

Pictures of the next CBX 4 release, taken in a demo store before it was final, in light and dark (the docs show the one that matches your reading theme). They show one variant each; the text below covers the others.

![The product list on a wide screen: title and Sort by, tabs with All chosen, the featured product as a wide card with picture, eyebrow, description, from-price and Configure, then the grid of product cards; the advisor's round button bottom right.](img/product-list-1440.webp)

*The product list · wide screen, 1440 px*

![The product list on a phone: title, Sort by, wrapping tabs and the featured card stacked; the back-to-top button and the advisor's round button at the right edge.](img/product-list-390.webp)

*The product list · phone, 390 px wide*

## What is on it

1. **Head**: the title (the menu item's page heading where the host shows one, else the list's
   title) and the list's **Description**; **Sort by** (`cb-select`) on the line of the tabs, at its end, or under them over
   the full width where the list is narrow (its own width decides, not the window's). It is shown only with
   more than one sort option and more than one product. "Recommended" (the list's own order) is always
   offered; "Price, low to high" and "Name" as the store chose (Settings › Storefront pages). Where label and field do not fit on one line in full
   (German on a 320px phone), the label stands above the field and the field takes the width.
2. **Tabs** (`cb-chips`): "All" (the main list) first, then the other lists its products belong to, each a
   link to that list's page, by title or in the lists' own order (**Order of the category chips**). Each
   chip carries `data-cb-list-id`. The current one carries `aria-current`. A category's page has the same row, its own
   title and description, and its own featured product.
3. **Prices-on-request note** (`cb-notice`), once above the cards, while prices are on request.
4. **Featured product**, when the list has one: a larger card with a 16:9
   picture, the eyebrow "Featured", a `cb-price-lg` price and a primary button.
5. **The grid** of product cards (`article.cb-product-card`): picture (4:3), title, rating, a teaser
   of two lines (the product description as plain text), then the foot with the price and the
   actions.
6. **Show more**: "Showing %s of %s products" and the button.

Card actions: **Configure** (a text link with an arrow, `.cb-product-card-cta`), or **Buy**, or
**View**, as the variants below say. An outline **Buy** (read to screen readers as "Buy %s as
shown") appears beside Configure where the product can be bought as shown.

## Interactions

What each control does, what the shopper sees while it works, and where they end up. Tabs,
sorting and "Show more" change the list in place, the product finder opens over it; everything
else leaves the page.

| Control | What happens | Feedback | Afterwards | Phone |
|---|---|---|---|---|
| A tab (**All** or a category) | Goes to that list's page. Where the website's page around it is the same, it is fetched and swapped in place: the tab is marked current (`aria-current`) at once, then title, description, sort, tabs and results change, and the website's breadcrumb and language switcher with them. Else (a list with a menu item of its own or another list template, WordPress or Magento, Google Analytics e-commerce on) the page loads. | The results get `aria-busy`; after 150 ms a veil and a spinner cover the cards, which stay where they are. A quicker answer shows nothing. | The focus stays on the tab. The count line ("Showing %s of %s products") or "No products in this category yet." is announced. The address and the tab title follow ("Workshop - Products"), with a new history entry. | Same; the tabs wrap |
| **Sort by** | Choosing an order fetches the list in that order and swaps it in place | As the tabs | The focus stays on the select; the count is announced; the address follows, with a new history entry | Same |
| **Show more** | Fetches the longer list and appends the cards that are new | The button reads "Loading…" and is not pressable (`.is-busy`, `aria-disabled`) | The focus moves to the first new card's title; the new count is announced. The address follows without a new history entry. | Same |
| **Show all products** (empty list) | A link to the main list, the one **All** leads to, or to the list set in **Product List for continue shopping** | Normal link | That list | Same |
| A card's title or picture | Loads the product | Normal link. The picture is a link for the mouse only (`tabindex=-1`, hidden from screen readers); the title is the keyboard's way. | The [product page](product-page.md) if the product has one, else the [configurator](configurator.md). A product with neither has no link. | Below 576px the title's link covers the whole card body |
| **Configure** | Loads the configurator on the product's first page | Normal link | [Configurator](configurator.md) | Same |
| **Buy** (product without configurator) and the outline **Buy** beside Configure | Puts the product in the cart without leaving the page first, then loads the next page | The button is busy (`.is-busy`, `aria-disabled`) until the next page is there; it cannot add twice | The [cart](cart.md). If the product still needs an answer: the [configurator](configurator.md) on the page of the first missing question, with the host's message "Before finishing the configuration you have to make a choice for these required questions:" and their names. A refusal shows in a browser alert and the button is given back. | The outline Buy is hidden below 576px |
| **View** | Loads the product page | Normal link | [Product page](product-page.md) | Same |
| The rating's count ("1 review", "%s reviews") | Loads the product page at its reviews; a product without a page opens its reviews as a page | Normal link | [The reviews](product-page.md#the-reviews); how to change the stars: [Customize the reviews](product-page.md#customize-the-reviews) | Same |
| **Product advisor** (floating button, product finder on) | Opens the chat window beside the list | Not shown until its script has loaded | [The product advisor](configurator.md#the-product-advisor); the focus goes to the message field | A 48px round button; below 576px the window becomes a sheet and the field does not take the focus |

The browser's Back and Forward walk through the categories and sort orders shown before, in place.
If a fetch fails, the page loads the same address the normal way, so the shopper still gets there.
A click with Ctrl, Cmd, Shift or the middle button opens a list in a new browser tab as usual. Without
JavaScript the tabs and "Show more" are plain links and **Sort by** gets a **Sort** button.

## How it connects

| Direction | Screen | When |
|---|---|---|
| From | A menu item or a link to the list (`view=productlist&list_id=`) | Always |
| From | [Cart](cart.md#interactions), **Add another product** and **Continue Shopping** | **Product List for continue shopping** names this list |
| From | [Product page](product-page.md#what-is-on-it), the breadcrumb | The product page shows its own breadcrumb (not on Joomla) |
| From | Another product list, **Show all products** | That list is empty and this one is set in **Product List for continue shopping** |
| To | [Product page](product-page.md) | Card title or picture, **View**; the product has a detail page |
| To | [Configurator](configurator.md) | **Configure**; the title or picture of a configurable product without a detail page; **Buy** when a required answer is missing |
| To | [Cart](cart.md) | **Buy**, **Buy** beside Configure (`card-simple`, `card-configurable` with Buy) |
| To | [The reviews](product-page.md#the-reviews) (on the product page) | `ratings`: the product has at least one review with a rating |
| To | [The product advisor](configurator.md#the-product-advisor) (panel) | `product-finder` |

<!-- FLOWS: generated by docs/internal/tools/storefront_flows.py -->
**In these flows:** [From product to order, by Commerce mode](flows.md#from-product-to-order-by-commerce-mode) · [Prices: shown, on request or hidden](flows.md#prices-shown-on-request-or-hidden)
<!-- /FLOWS -->

## Variants

| Variant | When | What changes |
|---|---|---|
| `prices-shown` / `-on-request` / `-hidden` | [Price state](../../functional/com_configbox_storefront_screens.md#12-price-state-shown-on-request-or-hidden) | Per card, in this order: was-price, **Custom Price Text**, the price, a *from* price for a configurable product whose base price is 0, else "Price on request". With prices on request, one note above the cards. "Price, low to high" is offered only while prices are shown. |
| `card-configurable` | The product has configurator pages | **Configure**, plus an outline **Buy** when **Show buy button on product list page** is on, the product has **Offer to buy it as shown, without configuring**, the preset configuration is complete and, with Commerce on, the visitor may order or request quotes |
| `card-simple` | No configurator pages | **Buy** when **Show buy button on product list page** is on and, with Commerce on, the visitor may order or request quotes; else **View** when there is a detail page, else no button |
| `ratings` | **Enable Reviews** on the product (or *Use default* with **Reviews for Products** on), and at least one review with a rating | Stars and count; the count links to the reviews |
| `featured` | The list has a **Featured product** | A larger card first |
| `product-finder` | **Enable the product finder on product list and product pages** (AI licence) | A floating button with a chat window: see [Configurator › advisor](configurator.md#the-product-advisor) |

The picture and title lead to the detail page if the product has one (**What kind of product
detail page do you want to use?**), else to the configurator. A product with neither has no title
link.

## States and messages

| State | What the shopper sees |
|---|---|
| `list-not-found` | "Product list not found." (an unpublished or missing list) |
| Empty category | "No products in this category yet." (`cb-notice`) with **Show all products**. On a category's page it leads to "All"; on a list without tabs to the list in **Product List for continue shopping**, and without one there is no button. |
| Loading | After 150 ms a veil and a spinner over the results (`aria-busy`). "Show more" shows "Loading…". |
| Count | A polite live region announces the count text after a tab, a sort or "Show more". |
| After "Show more" | The focus moves to the first new card's title. |
| Buy busy / failed | The button shows its busy state; a failure shows a browser alert (this page has no error dialog). |
| Missing picture | The store's **Default Product Image**; with none set, an empty 4:3 box in the border colour. |

## Phone and tablet

- The grid fills the width with cards at least 17.5rem wide, at any screen size.
- On a card at least 22rem wide, price and actions share one row; narrower, they stack: **Buy** at the card's
  left edge under the price, **Configure** at its right. One action alone stands at the left.
- **Below 576px** each card becomes a compact row: a 112px picture on the left, the body on the
  right. The teaser and the outline **Buy** beside Configure are hidden, and the whole card body opens the product.

## Data

What the templates have to show, where it comes from, and its shape. Every product list template
reads from `$this`, the view object; `views/productlist/view.html.php` declares each property with a
doc comment, so that file is the list of what a template can use.

| On `$this` | What it holds | Comes from | Shape |
|---|---|---|---|
| `productList` | The list: title, description, template, sorting, featured product | `ConfigboxModelProductList::getProductList()`, which reads `ConfigboxModelLists::getRecord()` | The `product-list` record: `generated/records/read/product-list.php` (`ConfigboxRecordProductList`); the API schema is `generated/schemas/read/product-list.json` |
| `products` | Every product of the list, in the list's own order; `description` holds the HTML after content plugins only for the cards of this request (see below) | `ConfigboxModelProductList::getProductsForList()`, one `ConfigboxCacheHelper::getProduct()` each | The `product` record (`generated/records/read/product.php`, `ConfigboxRecordProduct`) plus what `ConfigboxCacheHelper::augmentProduct()` adds: prices and tax rates, `isConfigurable`, `firstPageId`, `prod_image_href`, `priceLabel`. `classes/datahelpers/ConfigboxProductData.php` lists the keys by hand |
| `shownProducts`, `featuredProduct` | The cards of this request (filtered, sorted, cut to the page size); the product shown large above them, or `null` | the view class (`prepareBrowsing()`) | Products as in `products` |
| `prices` | Per product of this request's cards (`shownProducts`, `featuredProduct`; every product while sorted by price): what stands where the price would be | `ConfigboxStorefrontCatalogHelper::getPriceDisplay()` | Arrays keyed by product id, each with `visible`, `figure`, `format`, `text`, `was`, `amount`, `recurring`, `recurringWas`, `recurringLabel` (described in that method's doc comment) |
| `teasers` | Per product: the list description as plain text, the line under the card's title | `ConfigboxStorefrontCatalogHelper::plainText()` | Strings keyed by product id |
| `productRatingAverages`, `productRatingCounts`, `productRatingStarHtml`, `productRatingCountHtml` | Per product: the average rating, the number of reviews, and both as ready HTML | `ConfigboxModelReviews::getRatingInfoList()`, `ConfigboxRatingsHelper` | Arrays keyed by product id (numbers and HTML strings) |
| `categories`, `categoryId` | The filter chips (every other published list that holds products of this one), in the order the store chose, and the chosen one, 0 for all | the view class (`getCategories()`, protected: a view override can sort its own way), titles and `ordering` from `ConfigboxModelLists::getRecord()` | Plain arrays with `id`, `title`, `ordering`, `url`, `current`; an int |
| `sortOptions`, `sort`, `sortFormAction`, `sortFormFields` | The orders offered (key => label), the chosen one, and the sort form's address and hidden fields | the view class | Arrays of strings and strings |
| `matchCount`, `shownCount`, `pageSize` | Products that match the filter, cards shown, cards per "Show more" | the view class, `ConfigboxModelProductList::getPageSize()` | Ints |
| `urlsConfiguratorPage`, `urlsProductPage`, `urlsProductLink`, `urlsAddToCart`, `urlsBuy`, `urlsReviewsPage`, `urlShowMore`, `urlAllCategories`, `urlShowAllProducts` | The addresses of the cards' links and buttons, and of the browsing controls; `''` where a product has no such link | the view class (`KLink::getRoute()`) | Strings keyed by product id; strings |
| `showPricing`, `showPricesOnRequest`, `canQuickEdit`, `useGaEnhancedTracking` | Whether prices show, whether the "Prices on request" note shows, quick edit, GA e-commerce | `ConfigboxConfiguratorApiHelper`, `ConfigboxPermissionHelper`, settings | Booleans |
| `pageHeading`, `documentTitle`, `params` | The H1, the browser tab's title, the host page's parameters | the list's title, the host (a Joomla menu item) | Strings; `KStorage` |

**Only the cards of this request are prepared.** The teaser, the price and the addresses (`teasers`, `prices`, `urls*`)
exist for `shownProducts` and `featuredProduct`, not for every product of the list: a card's price runs the configurator
once per product, and preparing a list of a thousand on every request made it take seconds. A template of a store's own
that shows more products than those calls `$this->prepareCard($product)` for each of them first (protected, so a
template's `$this` can call it). The price of a product is kept until the next cache clear, in the file cache, so that it
outlasts APCu emptying itself when a large catalogue fills it (`ConfigboxCacheHelper::writeToCache()`'s `$durable`).

The list and the products are property-driven models (`ConfigboxModelLists` and `ConfigboxModelProducts`
define their properties, see [KenedoModel](../../technical/com_configbox_kenedo_model.md)), so their
shape is generated ([Type generation](../../technical/com_configbox_type_generation.md)). Records can
carry fields a store added through `model_property_customization/`: they appear in `getRecord()` and
`getRecords()`, so in `$this->productList` and every product here, and, once the store re-runs
`configbox:generate-types`, in its generated shapes. The product as the Commerce API and webhooks give
it: [`product` payload](../../technical/reference/webhooks/payload-product.md). The same catalogue as a
customer's AI agent reads it: [`cbx_shop_list_products`](../../technical/reference/storefront-mcp/cbx_shop_list_products.md).

To give a template more to show, override the view class or the model as
[Controllers & models](../com_configbox_overriding_controllers_and_models.md) describes, and read the
added value from `$this` in your template override.

## Technical details

Where a coding agent looks:

- Change the markup: [Overriding views and templates](../com_configbox_overriding_views_and_templates.md), with the templates in the table above; a list's **Template** field picks another file.
- Restyle: [the design guide](../com_configbox_storefront_design.md) for tokens and component classes, [Assets and AMD](../com_configbox_assets_and_amd.md) for `custom.css`.
- Add behaviour: [Assets and AMD](../com_configbox_assets_and_amd.md) for your own modules and `cbViewInjected` (fired after every swap and "Show more"); server-side reactions, such as `onConfigBoxAddToCart` after Buy, in [Events and observers](../com_configbox_events_and_observers.md).
- Change a text: [Language overrides](../com_configbox_language_overrides.md), with the keys above.
- Change what a request does: [Overriding controllers and models](../com_configbox_overriding_controllers_and_models.md) (controller `cart` for Buy, `reviews` for the reviews; the list itself is the view `productlist`).
- What the screen is for: [US-1.1 and US-1.4](../../functional/com_configbox_user_stories.md#epic-1--browse--discover); what decides its variants: [price state](../../functional/com_configbox_storefront_screens.md#12-price-state-shown-on-request-or-hidden) and [the screens](../../functional/com_configbox_storefront_screens.md#4-the-screens).

- `cart::initLinkTasks` matches Buy by the action `task=addProductToCart`, not by class, so a custom card keeps working as long as its form still posts to that address. The busy button gets `.is-busy` and `aria-disabled`.
- `productlist.js` swaps every `[data-cb-plist-region]` of the refetched page and fires `cbViewInjected`; a custom template keeps those attributes (and `data-cb-plist-title` on the root, the browser tab's title) or the page loads instead. The regions: `edit`, `head`, `sort`, `filter`, `results`. A template without `head` still works: its tabs load the page.
- Card classes worth targeting: `.cb-product-card-picture`, `-body`, `-title`, `-rating`, `-teaser`, `-foot`, `-actions`, `-cta`; buttons `.link-configure`, `.link-buy`; GA hooks `.trigger-ga-track-product-click`, `.trigger-ga-track-add-to-cart`.

The override paths per platform are in [Overriding views and templates](../com_configbox_overriding_views_and_templates.md); scripts in [Assets and AMD](../com_configbox_assets_and_amd.md).

## Its address

Every list has one address, which its tab, the canonical link, the language switcher and the site search use. See
[SEF URLs](../../platform/joomla/com_configbox_sef_urls.md#product-lists-the-lists-own-segment) for the rule and the redirects.

What a store can change without touching core:

| Want | Where |
|---|---|
| Another row of tabs | `templates/productlist/filter.php` alone, the rest of the page stays core's. On `$this`: `urlAllCategories`, `allCategoriesInPlace`, `categoryId` (0 on the main list), `tabListId` (whose row it is), `categories` (each `id`, `title`, `url`, `current`, `inPlace`). Keep `data-cb-plist-region="filter"`; a link with `data-cb-plist-in-place` is opened without a page load, one without is an ordinary link. |
| Which list's row a page shows, which tabs there are | methods of `ConfigboxViewProductlist`: `getTabListId()`, `getCategories()`, `getTabUrl($listId)`, `opensInPlace($listId)` |
| Title of the browser tab, breadcrumb, canonical link | `prepareDocumentTitle()`, `prepareHostPage()` |
| Parts of the website around the list that change with a tab (breadcrumb, language switcher of your template) | `getHostPartSelectors()`: CSS selectors, printed as `data-cb-plist-host-parts` on the root. Keep the breadcrumb on one line on phones: a second line would push the list down when a tab opens |
| Which addresses redirect | methods of `ConfigboxControllerProductlist`: `getRedirectUrl($listId)`, `getRequestedListId()`, `isPageView()` |
| Words no list or product may have | the event [`onConfigboxGetReservedAddressWords`](../com_configbox_events_and_observers.md#addresses) |
| The field itself | `model_property_customization/lists.php`, property `label` |

How to override a view's or controller's method:
[Overriding controllers and models](../com_configbox_overriding_controllers_and_models.md).

Not customizable: the order in which the router reads a word (product, list, former words). It runs before the customization
folder's classes are asked.

## Settings that change it

| Setting | Where | Effect |
|---|---|---|
| **Products per page in product lists** | Settings › Storefront pages | Cards shown first and added by "Show more" (4 to 96, default 12) |
| **Customers can sort by price**, **Customers can sort by name** | Settings › Storefront pages | The choices of **Sort by** besides "Recommended"; with none, the field is left out (both on by default) |
| **Order of the category chips** | Settings › Storefront pages | By name (default) or as in the lists - the **Ordering** column of Product lists |
| **SEF Segment** | The list | The last word of its address |
| **Featured product**, **Sort products by**, **Description**, **Template** | The list | Featured card, default order ("Name" is offered only with manual ordering), the text above, a template of its own |
| **Show buy button on product list page** | Product (or the store's default) | Buy, and the outline Buy beside Configure |
| **Offer to buy it as shown, without configuring** | Product | The outline Buy beside Configure |
| **Custom Price Text** | Product | Text beside or instead of the price |
| **Show Prices** | Product › price overview | Keeps this product's prices off the list |
| **Enable Reviews**, **Reviews for Products** | Product, Settings › Reviews | Rating row |
| **Enable the product finder on product list and product pages**, **Corner of the product advisor** | Settings › AI Configurator Assistant | The floating button and its chat window |
| **Colour scheme of the storefront** | Settings › Storefront pages | Light, dark or the website's |
| **Default Product Image** | Settings | Picture fallback |

## Easy to overlook

- **No rating row at zero reviews**, so the first review cannot be written from the list.
- Long product names: the title wraps; the teaser is clamped to two lines.
- The browser tab's title names the category too, for example "Workshop - Products".
- The featured card's picture, like every card's, is a link for the mouse only; the keyboard and
  screen readers use the title.
- Flow: [From product to order](flows.md#from-product-to-order-by-commerce-mode),
  [Prices](flows.md#prices-shown-on-request-or-hidden).
