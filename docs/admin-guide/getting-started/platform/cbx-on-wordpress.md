---
sidebar_position: 2
sidebar_label: CBX on WordPress
description: What is different when your CBX store runs on WordPress — logging in, the menu, and putting CBX content on your pages.
---

# Run CBX on a WordPress site

> **Audience:** store admins on WordPress-hosted stores · **Scope:** the few things that work differently on WordPress · **Last reviewed:** 2026-12-19

**What this does** — Shows you where CBX lives in the WordPress admin and how CBX
content appears on your site's pages. Everything else in this guide — products, rules, pricing,
commerce, orders — works exactly the same whether your store runs on WordPress, Joomla or
Magento, so this is the only WordPress-specific article you need.

## Before you start

- You need a WordPress account with permission to edit pages — that's the level CBX
  requires for its admin screens. If you don't have one, ask whoever runs your site.

## Log in and find CBX

1. Open your site's address followed by `/wp-admin` and sign in with your WordPress
   username and password.

   ![The WordPress login screen](../img/wordpress-admin-login.webp)

2. In the left admin menu, click **CBX**. You land on the CBX **Dashboard**, and the CBX menu
   (Products, Commerce, Settings and the rest) opens in WordPress's own admin menu, under **CBX**.
   On a phone it is folded instead: tap **CBX menu** at the top of the page.

From here on, the screens are identical to every other CBX store — when an article in this
guide says "go to **Products**" or "open **Settings**", it means this CBX menu.

## How CBX appears on your site

Your storefront pages (the product list, the configurator, cart, checkout, the customer's
account area) are served by the CBX plugin — you don't have to build them. Two things are
useful to know:

- **CBX keeps WordPress in sync by itself.** For every product list, product and
  configurator page you create in the CBX menu, the plugin maintains a matching WordPress
  entry behind the scenes — that is what gives them real addresses on your site (the cart and
  account area get their own, too). You never edit these entries directly; manage everything in
  the CBX menu and the pages follow.
- **You can also place CBX on any ordinary WordPress page** with the `configbox`
  shortcode. Paste one of these into the page editor:

  | Put on the page… | Shortcode |
  |---|---|
  | A product list | `[configbox view="productlist" id="1"]` |
  | One product's configurator | `[configbox view="product" id="12"]` |
  | A single configurator page | `[configbox view="configuratorpage" id="1"]` |
  | The cart | `[configbox view="cart"]` |
  | The checkout | `[configbox view="checkout"]` |
  | The customer account area | `[configbox view="user"]` |
  | The currency switcher | `[configbox view="blockcurrencies"]` |

  The `id` is the product list's, product's or configurator page's ID — in the respective
  CBX list, point at the record's link and the tooltip reads *ID 12*. Use `configuratorpage` only when you deliberately want one
  step of a configurator on a page of your own; normally `product` is what you want, because it
  brings the whole configurator with it.

  Shortcodes written for older CBX versions keep working: `productlisting` is still
  accepted as the old spelling of `productlist`. Use `productlist` in anything new.

## What happens next

You know where everything lives — from here, the rest of the guide applies unchanged. Continue
with [Work the list and edit screens](../the-admin-screens.md), then build your first product.

## Good to know

- **Protect the private folders on nginx, Caddy or IIS.** CBX keeps invoices, credit notes and the
  store's own files in `wp-content/uploads/cb-customer-data/private` and `.../cb-store-data/private`.
  Only Apache reads the `.htaccess` that keeps visitors out; other web servers need a rule of their
  own - see [Protect the private folders](../protect-the-private-folders.md). The dashboard checks it.
- **One login, one customer.** Your customers use their normal WordPress accounts; CBX
  picks the login up automatically — someone who fills a cart as a guest and then logs in keeps
  their cart.
- **Multilingual sites** translate CBX's own texts (product names, questions, answers) in
  the CBX edit screens — the flag icons next to translatable fields. WordPress itself has only one
  language, so your pages, menus and the language picker need a second plugin. **CBX Languages** is free,
  comes with CBX and covers the basics: install it with one click under **CBX → Website languages** (see
  [Install CBX Languages and add a language](install-cbx-languages.md)). **[WPML](https://wpml.org)** is a
  full multilingual plugin from another developer, bought separately; CBX works with it too. If WPML is
  active, CBX Languages pauses itself. To choose between them, see
  [Understand what several languages need on WordPress](languages-on-wordpress.md).
- **CBX settings are not under WordPress → Settings.** They live at **CBX →
  Settings**, inside the CBX menu.
- **Command-line tools for your developer or host.** CBX ships maintenance commands for
  WP-CLI (`wp configbox …`), and a developer can add store-specific ones (an order export for
  your ERP, say) that appear as `wp configbox custom …`. Nothing you need day to day — just know
  it exists when your developer asks. For developers → `docs/technical/com_configbox_cli_commands.md`.
- **Running WooCommerce as well?** CBX does not feed the WooCommerce cart and checkout — it
  brings its own, and that is what this guide describes. The two can coexist on one site, but a
  configured CBX product goes through the CBX checkout. If you need it to reach
  WooCommerce instead, talk to CBCRV LLC, the licensor of CBX, before you plan your store.

## Troubleshooting

- **No CBX entry in the admin menu?** Your account lacks the page-editing permission
  CBX requires, or the CBX plugin is deactivated under **Plugins** — ask your site
  administrator.
- **A page shows the shortcode text instead of the store?** The shortcode sits in a formatted
  block (a code or quote block) rather than a plain paragraph or a **Shortcode** block — or the
  CBX plugin is deactivated under **Plugins**.
- **The page says `Unknown shortcode`?** The `view` value is misspelled — compare it letter by
  letter with the table above.
- **The page is blank where the store should be?** The `id` points at a record that no longer
  exists or isn't published. Open the matching CBX list screen and check the ID.
