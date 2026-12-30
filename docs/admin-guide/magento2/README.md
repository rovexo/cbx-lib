---
sidebar_label: CBX on Magento 2
sidebar_position: 1
description: What changes when CBX runs inside a Magento 2 store — and which parts of this guide apply to you.
---

# CBX on Magento 2

> **Audience:** store admins on Magento 2 · **Scope:** what is different on Magento, and which parts of this guide apply · **Last reviewed:** 2026-12-30

**TL;DR** — On Magento 2, CBX is the **configurator**; **Magento is the shop**. You build
products, questions, rules and prices in CBX and attach them to your Magento catalog
products — cart, checkout, orders, customers, emails, taxes, shipping and payment are all
handled by Magento, exactly as for any other Magento product. Roughly half of this guide
therefore isn't for you; this page tells you which half, so you never go looking for a screen
that isn't there.

## Articles

1. **[Connect a CBX product to a Magento product](connect-a-magento-product.md)** — the
   one Magento-specific task: making a catalog product configurable.

## Who does what — the one table to internalize

| Job | Done in | Where |
|---|---|---|
| Building the configurator — products, pages, questions, answers, rules, prices, visual preview | **CBX** | **CBX** in the Magento admin |
| Product catalog, listings, product pages | **Magento** | **Catalog → Products** |
| Cart & checkout | **Magento** | the standard Magento storefront |
| Orders, invoices, shipments, credit memos | **Magento** | **Sales → Orders** |
| Customers and accounts | **Magento** | **Customers** |
| Order emails (confirmations, invoices, shipments) | **Magento** | Magento's transactional emails — CBX sends **no** order email here; its mails about quotes, invitations and approvals go out through Magento's mail |
| Taxes | **Magento** | tax classes/rules on the Magento product; configurator prices follow them |
| Currencies, price display, languages | **Magento** | store configuration and store views |
| Shipping & payment methods | **Magento** | Magento's shipping/payment setup |
| Discounts & promotions | **Magento** | cart price rules, applied on top of the configured price |

## Your CBX menu is shorter — that's normal

You reach CBX through the **CBX** entry in the Magento admin sidebar. It opens the whole CBX menu,
with your products in the first column:

![The CBX entry in the Magento admin menu](img/magento-menu-configbox.webp)

Because Magento owns the shop, the CBX menu on Magento leaves out the shop screens. Compared
with this guide's [getting-started menu tour](../getting-started/README.md):

| What you have on Magento | What is hidden on Magento |
|---|---|
| **Dashboard**, **Products**, **Calculations**, **Product Transfer**, **Materials** | **Product Lists** |
| **AI Assistant** (for administrators allowed to read visitor conversations) | **Orders**, **Customers**, **Payments**, **Reviews** |
| **Automation** (**Keys**, **Webhooks**, **Customer webhooks**), **Languages**, **Settings**, **Help** | **Store Information**, **Customer Fields**, **Notifications** |

The hidden jobs are done in the corresponding Magento screens (table above). Nothing is broken
and nothing needs enabling. Three more things differ:

- **Settings** has no **Payment Methods**, **Shipping** or **Countries and regions** section on Magento.
  On the other hosts those three sections hold the lists that used to be menu entries; on
  Magento the lists are Magento's own.
- The **Commerce** group (quotes, orders, companies, sales partners, **All customers**) appears
  only while Commerce is switched on. On Magento it never lists **Payments**.
- **Languages** has [CBX's texts translated by AI](../settings/add-a-language.md). Which languages your customers can choose
  still depends on your store views, and CBX makes no web addresses there: Magento has its own.

![CBX's dashboard inside Magento's back office (CBX > Dashboard): the store at a glance, the activity of the last 12 weeks, the quotes and orders by status, and the trend](img/configbox-admin-dashboard.webp)

## Which parts of this guide apply to you

| System | On Magento 2 |
|---|---|
| [Getting started](../getting-started/README.md) | **Read it** — the list/edit screen conventions and the dashboard work the same. Skip the menu entries your menu doesn't show. |
| [Products & configurator](../products/README.md) | **Fully applies** — this is your main manual. (Exception: *product lists* — Magento's catalog does that job.) |
| [Rules — conditional logic](../rules/README.md) | **Fully applies.** |
| [Pricing & calculations](../pricing/README.md) | **Fully applies** for building prices. Taxes and currency come from Magento, not from CBX screens. |
| [Customers, taxes, shipping & payment](../commerce/README.md) | **Skip it** — all of it is Magento's job. Exception: with Commerce switched on, the articles on quotes, companies and sales partners apply. |
| [Orders & daily operations](../orders/README.md) | **Skip it** — orders, customers, reviews and emails are Magento's. Only with Commerce switched on does CBX have its own **Quotes** and **Orders** screens; without it there are no order records inside CBX. |
| [Store settings](../settings/README.md) | **Partly applies** — the Settings screen exists, but its commerce/checkout sections — **Payment Methods**, **Shipping** and **Countries** among them — are hidden on Magento, and so are Store Information and Customer Fields. |

## Where the configured product shows up

When a customer configures a product and adds it to the cart, the Magento cart line shows the
selected answers as the item's option value, priced at the CBX-calculated price.

![A Magento cart line showing the configured answers under Configuration, at the CBX-calculated price](img/magento-cart-line.webp)

The Magento **order** carries the same selection summary plus the answer **SKUs** on the line
item — that is what fulfilment works from. From cart onward, everything (checkout, order status,
invoices, emails, refunds) is standard Magento — note the tax, shipping and totals above are all
Magento's, computed from the configured price.

## Good to know

- **CBX settings are not under Stores → Configuration.** They live in
  **CBX → Settings** — Magento's system configuration has no CBX
  section on purpose.
- **Look for orders in Magento**, under **Sales → Orders**. CBX has an **Orders** screen of its own only
  while Commerce is switched on.
- **CBX sends no order email on Magento.** If an article mentions order notification emails, that's
  the other platforms — here, Magento's emails cover the order flow. CBX's mails about quotes,
  invitations and approvals do go out, through Magento's mail.
- **Saved carts and CBX reviews** are part of CBX's own checkout on other platforms and are
  **not available** on Magento — use Magento equivalents where they exist. **Quotes** and the
  **customer area** are available with Commerce switched on; customers sign in with their Magento
  account.
- **The customer area's Orders tab lists the shop's orders**: the customer's Magento orders and,
  in a company account, their colleagues' (without **Reorder** on a colleague's order). An order
  opens with Magento's own order page. To send customers to Magento's **My Orders** instead, switch
  off **Show the shop's orders in the customer area** in the Commerce settings.
- **The cart follows CBX's prices.** When a price changes in CBX, the configured lines already in
  customers' carts take the new price. A line that can no longer be ordered as it is (a date that
  has passed its limit, for example) shows a message and stops the checkout until the customer
  changes it.
- **Switching CBX off** (disabling the module) leaves the rest of the shop working, but a cart that
  still holds a configured product cannot be opened until CBX is on again. Plan it for a quiet time.
- **One CBX configuration per Magento product.** A Magento product can carry exactly one
  CBX product link (see [connecting products](connect-a-magento-product.md)).

For developers and integrators (installation, command line, technical behavior) →
`docs/platform/magento2/com_configbox_magento2_platform_guide.md`
