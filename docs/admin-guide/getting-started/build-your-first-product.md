---
sidebar_position: 5
sidebar_label: Build your first product
description: From an empty store to a product visitors can configure - one small example with two questions, prices and a rule.
---

# Build your first product

> **Audience:** store admins · **Scope:** one small product from start to finish · **Last reviewed:** 2026-12-19

**What this does** — Walks you through one small example, a table with a choice of wood and an optional
drawer. You see how the parts of CBX work together, and each step links to the article with all the details.

## Before you start

- CBX is [installed](install-cbx.md) and the first steps of [Set up the store](run-the-setup-wizard.md)
  are done. Taxes and currency come first, because prices depend on them.

## The example

| Question | Answers |
|---|---|
| Which wood? | Beech, included · Oak, 120 more |
| Add a drawer? | No, included · Yes, 80 more |

The base price is 400. The drawer is available in oak only.

## Build it

1. **Create the product.** Go to **Products** and add a product. Give it a title and the base price.
   Leave the other sections of the form for later. → [Add a product](../products/add-a-product.md)
2. **Add a page.** A product has at least one page; the questions sit on it.
   → [Add pages and questions](../products/add-pages-and-questions.md)
3. **Add the two questions** to the page: "Which wood?" and "Add a drawer?".
4. **Add the answers** to each question, with the extra price where there is one.
   → [Add answers](../products/add-answers.md)
5. **Add the rule.** Give the answer "Yes" of the drawer question a rule, so that it is available only
   while "Oak" is selected. → [Rules](../rules/README.md)
6. **Publish** the product, its page, the questions and the answers.

## Put it on your website

- **Joomla:** nothing is visible before a **menu item** points at it. Add one of the type **Product**, or
  put the product into a product list and add a menu item for the list.
  → [CBX on Joomla](platform/cbx-on-joomla.md#build-your-storefront-with-menu-items)
- **WordPress:** the product has its own address already. To show it on a page of your own, use the
  shortcode. → [CBX on WordPress](platform/cbx-on-wordpress.md#how-cbx-appears-on-your-site)
- **Magento 2:** connect it to a product of your Magento catalog.
  → [Connect a CBX product to a Magento product](../magento2/connect-a-magento-product.md)

## Try it

1. Open the product in your store. The price starts at the base price.
2. Choose "Oak": the price goes up by 120, and the drawer can be added.
3. Choose "Beech": the drawer is no longer available.
4. Put it into the cart and place a test order.

Prices on the website can differ from the numbers you typed if your store shows them with tax.

## Where to read on

- [How a product fits together](../products/how-a-product-fits-together.md)
- [Prices that depend on sizes or quantities](../pricing/README.md)
- Or describe your product to the
  [AI Backend Assistant](../ai-assistant/run-your-store-with-the-backend-assistant.md), and it builds a first
  version with you.
