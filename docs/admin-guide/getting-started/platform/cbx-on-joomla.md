---
sidebar_position: 1
sidebar_label: CBX on Joomla
description: What is specific to Joomla — where the menu lives, the CBX menu item types that build your storefront, and clean URLs.
---

# Run CBX on a Joomla site

> **Audience:** store admins on Joomla-hosted stores · **Scope:** the few things that are specific to Joomla · **Last reviewed:** 2026-12-12

**What this does** — Shows you where CBX lives in the Joomla administrator and how your
storefront pages get built, which on Joomla means **menu items**. Everything else in this guide —
products, rules, pricing, commerce, orders — is the same on every host, and its screenshots are
taken from a Joomla store, so the rest of the guide will look exactly like your own admin.

## Before you start

- You need a Joomla account with access to the administrator and to the CBX component. If
  you don't have one, ask whoever runs your site.

## Log in and find CBX

1. Open your site's address followed by `/administrator` and sign in.

   ![The Joomla administrator sign-in screen](../img/admin-login.webp)

2. In the sidebar, open **Components** and choose **CBX**.

   ![Joomla's sidebar with Components open and the CBX entry highlighted](../img/joomla-sidebar-cbx.webp)

3. You land on the CBX **Dashboard**. The CBX menu — product tree included — opens right there in
   Joomla's sidebar, under **Components › CBX**. This is the menu the rest of this guide refers
   to.

From here on, when an article says "go to **Products**" or "open **Settings**", it means the CBX
entries under **Components › CBX**, not Joomla's other menus.

## The CBX menu in Joomla's sidebar

CBX looks and behaves like the rest of your Joomla administrator: Joomla's buttons, lists and
forms, in the light or the dark colour scheme you chose for Joomla, with **CBX** and a cube icon
in the page header.

- **The sidebar is wider on CBX screens**, to make room for the product tree. It returns to its
  normal width on every other Joomla page.
- **On other Joomla pages** CBX is a single entry under **Components**; its sub-entries appear
  once you are on a CBX screen.
- **Fold the CBX menu away** with the arrow on the right of the **CBX** entry, as with any other
  Joomla entry that has sub-entries; click it again to open it. It is open again on the next page
  you load.
- **With Joomla's sidebar collapsed** to icons, the CBX menu is hidden. Expand the sidebar to get
  it back.
- **Prefer the menu beside the screen?** Go to **System → Plugins**, open **System - ConfigBox**
  and set **ConfigBox menu in the admin sidebar** to **No**. The CBX menu then sits in its own
  column next to the content, as it does on other hosts. The switch is on by default.

  ![The System - ConfigBox plugin with the sidebar menu switch](../img/joomla-plugin-sidebar-switch.webp)

## Build your storefront with menu items

Products, product lists, the cart and the account area only reach your visitors once a **Joomla
menu item** points at them. This is the one job that works differently on other hosts, where a
shortcode or a catalog product does the same job.

1. Go to **Menus → `<your menu>` → Add New Menu Item**.
2. Give it a **Title**, then next to **Menu Item Type** click **Select**.
3. Open the **CBX** group and pick a type:

   ![The CBX group of Joomla's Menu Item Type picker](../img/joomla-menu-item-types.webp)

4. Fill in whatever the type asks for — a **Product List** item asks which list, a **Product**
   item which product.
5. **Save**.

### What each type is for

| Menu Item Type | Use it for |
|---|---|
| **Product List** | Your shop page — one of the lists you built under **Product Lists** |
| **Product** | A landing page for one specific product |
| **Configurator Page** | A configurator step on its own page |
| **Shopping Cart** | The cart |
| **Customer Account Page** | The customer's account — orders, quotations, addresses |
| **Customer area** | The customer's area of Commerce — quotes, orders, the company's people and addresses |
| **Company account request** | The form with which a company asks for an account |
| **Sales partner area** / **Sales partner account request** | The area of your sales partners, and the form with which a partner asks for an account |
| **Dealer locator** | The map and list of your sales partners |
| **Approvals** | The requests that wait for an approval |
| **Quotes (pricing)** | The quotes that wait for a price, for the people who price them |
| **Customer Login Form Page** / **Customer Register Form** / **Edit Customer Account Page** | The individual account screens, when you want them separately reachable |
| **Order Listing for Shop Managers** | An order list on the front end, for your shop managers |
| **Terms and Conditions Page** / **Refund Policy Page** | The legal pages the checkout links to |
| **Privacy Notice Page** / **Delivery Information Page** / **Imprint Page** / **Model Withdrawal Form Page** | The other legal pages of your shop |
| **Custom** | An anchor for a custom page built for you by a developer |

**Most stores need surprisingly few.** A **Product List** item, a **Shopping Cart** item and a
**Customer Account Page** item are usually the whole set: products and their configurator steps
get their addresses *underneath* the product list automatically, so you do **not** need a menu
item per product or per configurator page. Add a **Product** or **Configurator Page** item only
when you want something to live somewhere else in your site structure.

There is no *Checkout* menu item type — customers reach the checkout from the cart.

The setup assistant can make the menu items for you, in its **Menu items** step.

## Clean URLs

Joomla decides how your addresses look, under **System → Global Configuration → Site → SEO**.
Turn on both **Search Engine Friendly URLs** and **Use URL Rewriting**. A configurator page then reads like
`/en/demo-products/car/motor.html`. Without the first you get long `index.php?option=…` addresses. Without
the second the pages still open, but the addresses under `/cbx-api/` do not reach CBX: purchasing systems,
the AI assistant, the API and AI agents need them. See
[Switch on URL rewriting](../switch-on-url-rewriting.md#joomla).

Those readable path segments come from the **SEF Segment** field on each product and page — see
[Add a product](../../products/add-a-product.md). It is per language, and it must be unique: if you
reuse one, CBX refuses to save and tells you which product already has it.

## What else gets installed

Installing CBX adds a few Joomla extensions besides the component itself. You don't need to
configure them, but it helps to recognise them:

| Extension | Where | What it does |
|---|---|---|
| **System - ConfigBox** | **System → Plugins** | Lets CBX run on your site — leave it enabled. Also holds the switch for the menu in Joomla's sidebar |
| **User - ConfigBox** | **System → Plugins** | Keeps Joomla accounts and CBX customers in step |
| **Authentication - ConfigBox** | **System → Plugins** | Lets customers sign in during checkout |
| **ConfigBox - Console commands** | **System → Plugins** | Command-line tools for your developer or host |
| **Smart Search - ConfigBox** | **System → Plugins** | Puts your catalogue into Joomla's Smart Search |
| **Privacy - ConfigBox** | **System → Plugins** | Adds CBX's data to Joomla's privacy export and removal requests |
| **ConfigBox Currencies** | **Content → Site Modules** | An optional currency switcher you can publish in a template position |

## Good to know

- **Protect the private folders on nginx, Caddy or IIS.** CBX keeps invoices, credit notes and the
  store's own files in `components/com_configbox/data/customer/private` and `.../data/store/private`.
  Only Apache reads the `.htaccess` that keeps visitors out; other web servers need a rule of their
  own - see [Protect the private folders](../protect-the-private-folders.md). The dashboard checks it.
- **One login for your customers.** Shoppers use their normal Joomla account; someone who fills a
  cart as a guest and then logs in keeps that cart.
- **Multilingual sites:** CBX translates its own texts (product names, questions, answers,
  SEF segments) in its edit screens — the flag icons next to translatable fields — while Joomla
  handles the menus and pages around them. Joomla's **System - Language Filter** plugin has to be
  enabled, each language needs its own menu with a Home item and its own set of CBX menu items,
  and the languages have to be ticked in CBX under **Settings › Languages › Active Languages**.
- **Your template wraps CBX.** The configurator, cart and checkout render inside your normal
  template, so they inherit its fonts, colours and content width. A cramped configurator is nearly
  always the template's width, not a CBX setting.
- **CBX settings are not in Joomla's Global Configuration.** They live at **CBX →
  Settings**.

## Troubleshooting

- **No CBX under Components?** Your account lacks access to the component, or the extension
  isn't installed — ask your site administrator.
- **CBX is under Components, but its menu is not in the sidebar?** Either the sidebar is
  collapsed (expand it), or **ConfigBox menu in the admin sidebar** is set to **No** in the
  **System - ConfigBox** plugin — the menu is then in a column beside the screen. An
  administrator template without Joomla's standard sidebar also keeps the menu in that column.
- **A storefront page shows "not found" or lands on the wrong page?** The menu item for that view
  is missing or unpublished. Check **Menus** for a published item of the matching type.
- **URLs look like `index.php?option=com_configbox&…`?** Joomla's Search Engine Friendly URLs are
  off — turn them on in **Global Configuration → Site → SEO**, together with **Use URL Rewriting**.
- **CBX refuses to save a product because the SEF segment is taken?** Another product
  already uses that segment in that language. Open the product's **Others** section and enter a
  different one.
