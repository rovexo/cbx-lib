---
sidebar_label: Getting started
sidebar_position: 1
description: Pick your platform, log in, and learn the screens that work the same everywhere.
---

# Getting started

> **Audience:** store admins · **Scope:** orientation before any real work · **Last reviewed:** 2026-12-14

**TL;DR** — Everything you manage lives behind one menu in your site's admin area. Almost every
CBX screen is either a **list** (find, sort, publish, copy, delete) or an **edit form**
(fields grouped into collapsible sections, Save on top) — learn those two once and you can work
every screen in the store. The only thing that depends on your host is where that menu lives and
how your storefront pages get built — so start by picking your platform.

> **You are not on your own.** Any question about CBX gets an answer from an AI that has read
> this whole guide — see [Get answers with AI](../ai-assistant/get-answers-with-ai.md). And once
> the store is set up, the [AI Backend Assistant](../ai-assistant/run-your-store-with-the-backend-assistant.md)
> builds products, rules and prices for you from a description, and can take over much of the
> store's daily work while you watch.

## New here? Three steps

1. **[Install CBX](install-cbx.md)** — what your server needs, the download, the licence key.
2. **[Set up the store](run-the-setup-wizard.md)** — the setup assistant: your licence and business, languages, currencies and prices, then what your store will use.
3. **[Build your first product](build-your-first-product.md)** — one small example from start to finish.

Later: **[Update CBX](update-cbx.md)**.

## 1. Pick your platform

CBX runs inside Joomla, WordPress, Magento 2, or a Laravel or Symfony application. Read the one article for
*your* host and ignore the others:

- **[CBX on Joomla](platform/cbx-on-joomla.md)** — logging in at `/administrator`,
  **Components → CBX**, and building your storefront with CBX menu items.
- **[CBX on WordPress](platform/cbx-on-wordpress.md)** — logging in at `/wp-admin`, the
  CBX menu entry, and putting CBX content on your own pages with shortcodes.
- **[CBX on Magento 2](platform/cbx-on-magento2.md)** — Magento is the shop, CBX is
  the configurator; this pointer page sends you to the guide's dedicated
  [Magento 2 system](../magento2/README.md).
- **[CBX on Laravel](platform/cbx-on-laravel.md)** — signing in at `/cbx-admin`, the back office
  around the CBX menu, and the shop at `/shop` inside your website's own layout.
- **[CBX on Symfony](platform/cbx-on-symfony.md)** — the same for a Symfony application: signing in at
  `/cbx-admin`, your own sign-in security, and where the shop is on your website.

## 2. Follow the shared path

Everything past the host article is the same on every platform:

1. **[Log in and find CBX](log-in-and-find-cbx.md)** — where the admin area is and what the
   CBX menu contains.
2. **[Set up the store](run-the-setup-wizard.md)** — the **setup assistant**, one procedure in six
   phases: your store (licence, business, languages, currencies and prices, what it will use), then
   only the steps those features need. What is not required can wait on the dashboard.
3. **[Work the list and edit screens](the-admin-screens.md)** — the shared conventions: searching
   and filtering, adding, editing, publish/unpublish, ordering, copying, and how translatable
   fields work.
4. **[Read the dashboard](check-the-dashboard.md)** — the health-check screen: what its warnings
   mean and which ones need action.
5. **[Set up the store: the checklist](set-up-the-store-the-checklist.md)** — the dashboard's Store
   setup card item by item: who is told about requests, website groups, menu items.
6. **[Schedule the recurring scripts](schedule-the-recurring-scripts.md)** — the jobs your server
   runs on a schedule, and how to tell they are running.
7. **[Fill a demo store](fill-a-demo-store.md)** — load the example store **Fjordholm** into a
   test or demo site, to try every screen with realistic records.

## The CBX menu at a glance

| Menu item | What it manages | Read |
|---|---|---|
| **Dashboard** | The store's figures, recent orders, account requests, the Store setup card, health checks, update and licence status | [Read the dashboard](check-the-dashboard.md) |
| **Products** | The product tree — products, their pages, questions and answers | [Products](../products/README.md) |
| **Product Lists** | The catalogs your storefront shows | [Manage product lists](../products/manage-product-lists.md) |
| **Calculations** | The formulas, code expressions and matrices behind dynamic prices | [Pricing](../pricing/README.md) |
| **Materials** | Parts, part sources, kits, and the check, preview and history of materials lists | [Materials lists](../materials/README.md) |
| **Product Transfer** | Export products as a package and import them on another site | [Move products between sites](../products/move-products-between-sites.md) |
| **Commerce** | Only while Commerce is switched on: **Quotes**, **Orders**, **Dispatch** ([pack and ship](../orders/pack-and-ship.md)), **Payments**, **Carriers** ([live prices](../commerce/show-carriers-prices.md)), **Companies**, **Invitations**, **System accesses**, **PunchOut and purchase orders**, **Account requests**, **Sales territories**, **Regional sales managers**, **All customers**, **Customer Fields** and **Reviews** - the entries of features you use | [Customers, taxes, shipping & payment](../commerce/README.md), [Quotes](../orders/quotations-and-saved-carts.md) |
| **Orders**, **Customers**, **Payments**, **Reviews** | The store's checkout while Commerce is off: orders, customer records, payments received, review moderation | [Orders](../orders/README.md) |
| **Store Information** | Your company identity — used on invoices, quotes and emails | [Keep your store information current](../settings/keep-store-information-current.md) |
| **Customer Fields**, **Notifications** | Which customer fields appear in each flow; the status-triggered emails | [Tailor the customer fields](../settings/tailor-the-customer-fields.md), [Set up order emails](../orders/set-up-order-emails.md) |
| **AI Assistant** | The **Conversations**, the **Recommendations** and the **Agent activity** of AI assistants | [AI product assistant](../ai-assistant/README.md) |
| **Automation** | **Keys** (access for other systems and assistants) and **Webhooks** (messages to other systems when something happens) | [Manage keys](../settings/manage-api-tokens.md), [Connect webhooks](../settings/connect-webhooks.md) |
| **Settings** | The global configuration screen, in eight sections — including the **Payment Methods**, **Shipping** and **Countries and regions** lists | [Tour the Settings sections](../settings/tour-the-settings-sections.md) |
| **Conversion tracking** | What visitors did in your store, and the set-up of Google Analytics and Tag Manager | [Follow your conversions](../settings/follow-your-conversions.md) |
| **Languages** | The languages of your store: add one, have the catalogue translated by AI, check the texts | [Add a language](../settings/add-a-language.md) |
| **Help** | This guide, inside the back office | — |
| **Legacy checkout** | Only while Commerce is on: the **Orders**, **Customers** and **Notifications** of the checkout your store used before, folded at the bottom while you move over | [Orders](../orders/README.md) |

**Countries and regions**, **Shipping** and **Payment Methods** used to be menu entries of their own. They
are sections of **Settings** now: see [Set up taxes](../commerce/set-up-taxes.md),
[Set up shipping](../commerce/set-up-shipping.md) and
[Set up payment methods](../commerce/set-up-payment-methods.md).

> **Platform note (Magento 2):** on Magento-hosted stores the menu has no **Product Lists**,
> **Dispatch**, **Carriers**, **Orders**, **Customers**, **Payments**, **Reviews**, **Store Information**, **Customer Fields**
> or **Notifications**, and **Settings** has no **Payment Methods**, **Shipping** or **Countries and regions**
> section — Magento itself handles those jobs, so they are deliberately absent, not broken.
> [CBX on Magento 2](../magento2/README.md) explains who does what.
