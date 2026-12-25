---
sidebar_position: 5.8
sidebar_label: Configuration codes
description: Choose how a product's configuration code is made - from a pattern, from the SKUs, or by a system of your own.
---

# Give every configuration a code

> **Available from CBX 4.1.0.** CBX 4.0.x has only the pattern, in the materials list.

> **Audience:** store admins · **Scope:** the group **Configuration code** on the product, and codes on quotes and orders · **Last reviewed:** 2026-12-24

A configuration code such as `WB-1400-ST40-BE` says in one line what the customer chose. It goes with the item into the
cart, onto quotes, orders and invoices, to production and to your ERP.

## Before you start

The code is built from **SKUs**. Give the product and the answers that matter theirs first.

## Steps

1. Open the product (**CBX → Products**) and scroll to **Configuration code**.
2. Choose **How is the code made?**
   - **No configuration code** - the default.
   - **From a pattern** - you write it, for example `WB-{width}-{frame}`. In braces stands a question's **internal name**; it
     becomes the chosen answer's SKU, or what the customer entered.
   - **Automatically, from the SKUs** - the product's SKU, then the chosen answers' SKUs in the order of the questions, with
     the **Separator** between them. Answers without an SKU are left out; the form names them.
   - Further choices are ones your developer added, for example your ERP. They can have settings of their own.
3. Look at **Example, with the default answers**. Where a code comes from another system, press **Make an example**.

   ![The group Configuration code on a product: How is the code made? set to From a pattern, the pattern STR-{width}x{height}-{material}-{protection}-{climate}, and the example STR-800x2000-ST-IP54-P](img/configuration-code-product.webp)

4. Save.
5. To show the code to customers, switch on **Settings → Quote and order pages → Show the configuration code to customers**.

   ![The setting Show the configuration code to customers, switched to Yes](img/configuration-code-setting.webp)

## What happens next

The code is made when the item is in the cart, and again when the customer changes the configuration. Another quantity
keeps the code. Quotes and orders keep the code they were made with, whatever you change on the product later.

With the setting on, customers see the code under the product's name in the cart and on their quotes and orders.

![A desk in the cart, with the configuration code DESK-120-OAK-ANT-M1 under its name](img/configuration-code-cart.webp)

![A quote in the customer area: each item has its configuration code under its name](img/configuration-code-customer-quote.webp)

Your staff see the code on every quote and order in the back office, whether the setting is on or not.

![A quote in the back office: each item shows its SKU and below it the configuration code](img/configuration-code-quote-line.webp)

## When a code is missing

If a code cannot be made, for example because your ERP does not answer, the customer orders as usual and sees nothing of
it. On the quote or order in the back office the item says **No configuration code**, with the reason and the time. Press
**Generate the code again** when the cause is gone.

## Related

- [Build a materials list](../materials/build-a-materials-list.md)
- [Quote and order pages in the settings](../settings/tour-the-settings-sections.md)
- For developers: [Configuration code generators](../../customization/com_configbox_configuration_codes.md)
