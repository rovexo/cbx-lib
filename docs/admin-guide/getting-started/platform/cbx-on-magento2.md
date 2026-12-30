---
sidebar_position: 3
sidebar_label: CBX on Magento 2
description: Where CBX lives in the Magento admin, why the menu is shorter — and where the full Magento documentation is.
---

# Run CBX on a Magento 2 site

> **Audience:** store admins on Magento 2-hosted stores · **Scope:** pointers to the Magento-specific documentation · **Last reviewed:** 2026-12-12

**What this does** — Tells you the little that is different on Magento before you continue with
the shared path, and where the rest of the Magento story lives. Magento changes more than the
other hosts do — it has [its own system in this guide](../../magento2/README.md), so this page
stays short on purpose.

## Log in and find CBX

1. Open your Magento admin address and sign in.

   ![The Magento 2 admin sign-in screen](../../magento2/img/magento-admin-login.webp)

2. In the left sidebar, choose **CBX → Dashboard**.

   ![The Magento admin sidebar with the CBX menu open](../../magento2/img/magento-menu-configbox.webp)

From there the CBX screens are the same as on every other host.

## The essentials

- **CBX is the configurator; Magento is the shop.** You build products, questions, rules and
  prices in CBX and attach them to Magento catalog products — cart, checkout, orders,
  customers, emails, taxes, shipping and payment are all Magento's job.
- **Your CBX menu is shorter.** It has no **Product Lists**, **Orders**, **Customers**,
  **Payments**, **Reviews**, **Store Information**, **Customer Fields** or **Notifications**, and
  **Settings** has no **Payment Methods**, **Shipping** or **Countries and regions** section. Those parts of
  the menu this section describes are deliberately absent, not broken. With Commerce switched on, the menu
  has a **Commerce** group with **Quotes**, **Orders**, **Companies** and **All customers**; **Orders** there
  are CBX's records of orders placed from a quote or by a purchasing system. The **Automation** group has
  **Keys**, **Webhooks** and **Customer webhooks**.
- **With Commerce, your customers have CBX's customer area too.** They sign in with their Magento account,
  and its **Orders** tab lists the shop's orders when **Show the shop's orders in the customer area** is on.
- **Protect the private folders on nginx.** CBX keeps the store's own files and documents in
  `pub/media/rovexo/customer/private` and `pub/media/rovexo/store/private`. Magento's nginx
  configuration ignores the `.htaccess` that keeps visitors out - add the rule from
  [Protect the private folders](../protect-the-private-folders.md). The dashboard checks it.
- **The setup wizard is shorter too:** it stops after the language settings, because taxes,
  store information and currencies are Magento's own settings.

## Where to read on

- **[CBX on Magento 2](../../magento2/README.md)** — the Magento system of this guide: the
  who-does-what table, which parts of the guide apply to you, and how configured products show
  up in Magento carts and orders. **Read it before anything else in this guide.**
- **[Connect a CBX product to a Magento product](../../magento2/connect-a-magento-product.md)**
  — the one Magento-specific task: making a catalog product configurable.
- **[Magento 2 platform guide](../../../platform/magento2/com_configbox_magento2_platform_guide.md)**
  — for developers and integrators: installation, command line, technical behavior. The install
  itself is `composer require rovexo/cbx-magento:^4.0`, `bin/magento module:enable Rovexo_Cbx`,
  `bin/magento setup:upgrade` - CBX 4, the package Rovexo publishes on Packagist.
