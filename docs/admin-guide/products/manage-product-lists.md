---
sidebar_position: 7
sidebar_label: Manage product lists
description: The catalogs your storefront shows — membership, ordering, and templates.
---

# Manage product lists

> **Audience:** store admins · **Scope:** the Product Lists screen · **Last reviewed:** 2026-12-12

**What this does** — Product lists are the catalogs customers browse ("Demo Products" in the demo
store). A list decides which products appear together and in what order; a product can sit in
several lists, and a list typically backs one storefront page.

> **Platform note:** on **Magento 2** product lists don't exist — Magento's own catalog plays
> that role, so the menu entry is absent by design and the address of a list or of CBX's own product page
> answers "page not found". On **Joomla** and **WordPress** a list
> becomes a storefront page only when something points at it: on Joomla create a **menu item**
> of type *CBX → Product List*; on WordPress the plugin maintains a page per list
> automatically, and you can also place one on any page with the
> `[configbox view="productlist" id="…"]` shortcode. See
> [CBX on Joomla](../getting-started/platform/cbx-on-joomla.md) and
> [CBX on WordPress](../getting-started/platform/cbx-on-wordpress.md).

## Steps

1. Go to **Product Lists**, open a list or **Add**:

   ![The product list form](./img/product-list-edit.jpeg)

2. The fields, in the **General** section (the **Description** has a section of its own, folded
   until you open it):
   - **Title** per language, and an optional **Description** shown atop the list page.
   - **SEF Segment** per language (not on Magento) — the list's word in its address, e.g. `workshop` in
     `/products/workshop.html`. Leave it empty and it is made from the title. It stays when you change the
     title later; change it and the old address leads to the new one. A word that a product, another list or a page of
     the shop uses already gets a number, and a message says so after saving. On Joomla a list with a **menu item of its own** has
     that menu item's address instead.
   - **Template** — the layout that renders this list (Default unless your site has custom
     layouts).
   - **Active** — live or not.
   - **Sort products by** — **Title** (alphabetical) or **Manual ordering**: with manual
     ordering, drag the rows of the **Products** list by their grip into the order you want on the
     storefront.
   - **Featured product** (in the **Products in this list** section) — one product of the list shown large
     above the others. Pick any active product of the list; one you just added can be picked after you
     saved. If the product is later made inactive or taken out of the list, the list simply shows no
     featured product.
3. Manage membership from either side, whichever is handier:
   - here: the **Products in this list** section holds the **Products** list. **Add** opens a
     small form with **Product** and **List** — this list is already chosen; **Remove** takes the
     ticked products out of the list. Or
   - on the product form: tick the lists under *"In which product lists do you want to show
     this product?"*.
4. **Save**.

## What happens next

The storefront list page reflects membership and order immediately: the list's title and
description, then a card per product — its image, title, the first two lines of its *Description in
product lists*, its price (unless prices are hidden for the customer or the product) and
(if enabled) review stars. A card's picture and title lead to the product's detail page when it has
one, else to the configurator. Its actions:

- **Configure** for a product with a configurator, and next to it a quiet **Buy** ("buy as shown")
  when *Show buy button* is on **and** the product's preset answers already make a complete
  configuration — otherwise buying would only open the configurator with a list of missing answers. To
  always send customers through the configurator, set the product's **Offer to buy it as shown, without
  configuring** (section *Display in product lists*) to No.
- **Buy** for a product without a configurator (when *Show buy button* is on).

Customers can **sort** (Recommended — the list's own order —, Price low to high, and Name when the
list is in manual order) and, when the list's products are also in other product lists, **filter**
by those lists: each such list is a tab above the products, with an address, a heading and a description of its
own. So for categories, make one list per category
(*Workshop*, *Office* …) and put the products in it **as well as** in
the list your menu shows. It needs no menu item: its address is behind that list's (`/products/workshop.html`). The page shows 12 cards and a **Show more** button for the next 12
(**Settings → Storefront pages → Products per page in product lists**). A featured product stands above
its list's cards and is not counted among them. Category, sort and how many are shown are part of the page address, so a customer can
share or bookmark exactly what they see.

## Good to know

- A product in **no** list is reachable only by direct link — fine for hidden or link-only
  offers, usually an oversight otherwise.
- The way back on a product's page (*Products / Workbench*) leads to the first of its lists that has a page
  of its own - never to a list that is only a tab of another one.
- **Settings → Checkout → Product List for continue shopping** picks the list customers return to after
  adding to cart — point it at your main catalog.
- Lists are also a scoping device in the back office: the product tree's filter dropdown narrows
  to one list.
