---
sidebar_position: 3
sidebar_label: Log in and find CBX
description: Where the admin area lives, how to sign in, and what the CBX menu contains.
---

# Log in and find CBX

> **Audience:** store admins · **Scope:** getting into the CBX admin area · **Last reviewed:** 2026-12-12

**What this does** — Gets you into the back office where all store management happens, and shows
you the menu you'll use for everything else in this guide.

## Before you start

- You need an admin account for your website with access to CBX. If you don't have one, ask
  whoever set up your site.

## Steps

1. Open your site's **administrator area** in a browser. On a Joomla-hosted store that is your
   site's address followed by `/administrator`; on a WordPress-hosted store it is `/wp-admin`. On a
   Laravel or Symfony site, CBX has a back office of its own at `/cbx-admin`.

   ![The administrator login screen](./img/admin-login.webp)

2. Enter your **username** and **password** and sign in.
3. Open the CBX area. On Joomla: **Components → CBX** — see
   [Run CBX on a Joomla site](platform/cbx-on-joomla.md) for everything Joomla-specific. On
   WordPress: **CBX** in the left admin menu — see
   [Run CBX on a WordPress site](platform/cbx-on-wordpress.md) for everything
   WordPress-specific. On Magento 2: **CBX → Dashboard** in the admin sidebar — see
   [CBX on Magento 2](platform/cbx-on-magento2.md) for everything Magento-specific. On Laravel and Symfony
   there is nothing to open: the back office is CBX — see
   [Run CBX on a Laravel site](platform/cbx-on-laravel.md) or
   [Run CBX on a Symfony site](platform/cbx-on-symfony.md) for everything specific to them. The CBX
   screens themselves are identical on every host.
4. You land on the **Dashboard**, with the CBX menu on the left. On Joomla the menu is part of
   Joomla's own sidebar, under **Components › CBX**; on Magento 2 it opens from the **CBX** entry of
   Magento's sidebar; on WordPress it opens in WordPress's own admin menu, under **CBX** (a column beside
   the screen only while WordPress's menu is folded); on Laravel and Symfony it is the side bar of the
   back office:

   ![The CBX dashboard, with the CBX menu on the left](./img/dashboard.webp)

## What the CBX menu contains

The menu has the same entries, in the same order, on Joomla, WordPress, Laravel and Symfony; on Magento 2 the shop
entries are left out (see Good to know). From top to bottom:

| Part of the menu | Entries |
|---|---|
| Building the catalog | **Dashboard** · **Products** (opens the product tree) · **Product Lists** · **Calculations** · **Product Transfer** · **Materials** (Parts, Part sources, Kits, Materials check, Materials preview, Materials history) |
| **Commerce** | Quotes · Orders · Payments · Companies · Invitations · Account requests · Sales territories · Regional sales managers · All customers · **Customer Fields** · **Reviews** — shown only while Commerce is switched on, and open from the start |
| Daily work | **Orders** · **Customers** · **Payments** · **Reviews** — only while Commerce is off |
| Set up once | **Customer Fields** · **Notifications** — only while Commerce is off |
| **AI Assistant** | Conversations (shown only to administrators who are allowed to read visitor conversations) · Recommendations (shown to whoever has recommendations to act on) · **Agent activity** |
| **Automation** | **Keys** · **Webhooks** |
| System | **Store Information** · **Settings** · **Help** |
| **Legacy checkout** | **Orders** · **Customers** · **Notifications** of the checkout the store used before Commerce — only while Commerce is on, at the bottom |

Things about the **Commerce** group:

- While Commerce is on, **Payments** is listed there, with the quotes and orders it pays, and
  **Customer Fields** too — the fields your customers fill in belong to the same work.
- **Account requests** carries a yellow number while somebody is waiting for a decision.
- While sales partners are switched off, one dimmed entry — **Sales partners**, marked *off* —
  stands in for **Account requests**, **Sales territories** and **Regional sales managers**. It
  opens the screen that switches sales partners on.

**Legacy checkout** holds the orders, customers and order e-mails of the checkout your store used
before Commerce. They stay reachable while you move over, at the bottom of the menu, out of the
way of daily work.

**Countries**, **Shipping** and **Payment Methods** are not menu entries. They are sections of
**Settings**, each holding its lists — open **Settings** and unfold the section.

## What happens next

Every article in this guide starts from this menu — when a step says "go to **Products**" or
"open **Settings**", it means this CBX menu, not your site's general admin menus.

## Good to know

- **Groups open and close.** **Products**, **Materials**, **Commerce**, **AI Assistant**,
  **Automation** and **Legacy checkout** are groups: click the name to open or close it.
  **Commerce** is open when the page loads; **Products** holds the product tree rather than a
  list of links.
- **The menu shows where you are.** The screen you are on is highlighted, and the group that
  holds it is already open when the page loads.
- **On Magento 2 the menu is shorter** — the shop entries are absent, because Magento does those
  jobs. See [CBX on Magento 2](../magento2/README.md).
- **Two ways to edit.** Besides the back office, managers who are logged in on the **storefront**
  see edit buttons when hovering over products, questions and answers — the same edit forms open
  in place. Great for tweaking while seeing what the customer sees.
- If your admin session expires, CBX brings you back to the login screen — nothing you had
  already **saved** is lost.
