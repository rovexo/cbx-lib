---
sidebar_position: 6
sidebar_label: CBX on Laravel
description: What is different when your CBX store is part of a Laravel application — signing in, the back office around the CBX menu, and where the shop is on your website.
---

# Run CBX on a Laravel site

> **Audience:** store admins whose website is a Laravel application · **Scope:** the few things that work differently on Laravel · **Last reviewed:** 2026-12-29

**What this does** — Shows you where you sign in, what the back office around the CBX menu
offers, and where the shop is on your website. Everything else in this guide — products, rules,
pricing, commerce, orders — works exactly the same as on Joomla or WordPress, so this is the only
Laravel-specific article you need.

A Laravel website is built by a developer, and CBX is one part of it. Installing and updating CBX,
the website's languages and the design around the shop are the developer's work. Running the store
is yours, and that happens in the CBX back office.

## Before you start

- You need an account that may open the back office: an administrator's, or one with a role for
  the back office. The first administrator is made by whoever installed CBX. After that, an
  administrator adds colleagues in the back office itself.
- You need the address of your website. The back office is at that address followed by
  `/cbx-admin`, unless your developer chose another one.

## Log in and find CBX

1. Open your website's address followed by `/cbx-admin`. The **Sign in** page opens.

   ![The sign-in page of the CBX back office on a Laravel site](../img/laravel-admin-login.webp)

2. Enter your e-mail address and your password and click **Sign in**. If your account has a second
   sign-in step, the page **Confirm it is you** asks for the code from your authenticator app, a
   backup code or your passkey. With a passkey you can also enter your e-mail address, click
   **Sign in with a passkey** and leave the password out.
3. You land on the CBX **Dashboard**.

   ![The CBX back office on a Laravel site, with the menu in the side bar](../img/laravel-dashboard.webp)

The back office has two parts around every CBX screen:

- **The side bar** on the left shows your store's name and the CBX menu (Products, Commerce,
  Settings and the rest). **Toggle Menu** at its top folds it to a narrow strip; your browser
  remembers the choice. On a phone, tap **Menu** at the top of the page.
- **The top bar** has a button with your store's name, which opens your shop in a new tab, and a
  menu under your own name with **View shop**, **Sign-in security** and **Sign out**.

From here on, the screens are identical to every other CBX store — when an article in this guide
says "go to **Products**" or "open **Settings**", it means this CBX menu.

## Look after your own sign-in

Open the menu under your name and choose **Sign-in security**. The page shows how your account is
protected — **Password only**, **Second step on** or **Passkey on** — and lets you change your
password, add an authenticator app, make backup codes and add passkeys. It is part of the back
office: you do not need a customer account in the shop for it.

If you lose your device and your backup codes, sign in with your password and choose
**I have none of these any more** on the page that asks for the code. An administrator then resets
your sign-in under **Permissions → People**. See
[Decide who may do what](../../settings/decide-who-may-do-what.md).

## How CBX appears on your site

- **The shop has one address.** It is your website's address followed by `/shop`, unless your
  developer chose another one. Product lists, products, the configurator, the cart, the checkout
  and the customer's account are all below it, each with an address made of words, such as
  `/shop/conference-table`. You create the lists and products in the CBX menu and the pages follow.

  ![The shop's product list inside a Laravel website's own layout](../img/laravel-shop.webp)

- **A second language has its code in front:** `/de/shop`. Which languages the website has is
  set by your developer. The texts of your products you translate yourself in the CBX edit
  screens — the flag icons next to translatable fields.
- **CBX adds nothing to your website's menus.** A link from your home page or your main menu to
  the shop, to a product or to the customer's account is put there by your developer. To hand
  over an address, open the page in the shop and copy it from the browser.
- **The design around the shop is your website's own.** CBX's pages are shown inside your
  website's layout, with its header and footer.

## What happens next

You know where everything lives — from here, the rest of the guide applies unchanged. Continue
with [Work the list and edit screens](../the-admin-screens.md), then build your first product.

## Good to know

- **Customers and staff sign in at different places.** Your customers sign in and register on the
  shop's own pages. You and your colleagues sign in at `/cbx-admin`. One account can do both when
  it has a role for the back office.
- **Roles and people are managed in CBX.** Under **Permissions** an administrator makes roles,
  invites colleagues and decides what each role may do. See
  [Decide who may do what](../../settings/decide-who-may-do-what.md). Only the administrator mark
  itself is given by your developer.
- **There is no "keep me signed in".** The back office asks for your sign-in again when your
  session has ended. That is on purpose.
- **The private folders need no extra rule.** On Laravel, invoices, credit notes and the store's
  own files are kept outside the part of the website a browser can reach, whichever web server
  you use.
- **The recurring jobs need one line on the server.** Reminders, clean-ups and the other
  scheduled work run when your developer or hosting company has set up the one command that
  starts them every minute. See
  [Schedule the recurring scripts](../schedule-the-recurring-scripts.md).
- **E-mails can leave in the background.** By default CBX sends an e-mail at the moment an order or a quote
  is made. Your developer can let the website's queue send them instead, so that a slow mail server keeps
  nobody waiting; an e-mail that could not be sent is then tried again by itself.
- **Updates are installed by your developer,** with the website's own deployment, not from a
  screen in the back office. See [Update CBX](../update-cbx.md).
- **When the website moves to another address,** your developer writes the new address into the
  website's settings first. After that you correct **Store Information → Shop Website**, which is what
  invoices and mails print.
- **Light or dark** follows your browser's or your device's setting.

## Troubleshooting

- **The sign-in page says "The e-mail address or the password is not right", but the same sign-in
  works in the shop?** Your account has no role for the back office. Ask an administrator to give you one
  under **Permissions → People**.
- **A CBX screen says "This needs the permission …"?** Your roles do not include it. An
  administrator gives it to one of your roles under **Permissions**.
- **The back office has no colours and no layout?** The files for its design are missing on the
  server after an installation or update. Tell your developer; the installation command puts
  them back.
- **The code from your authenticator app is refused for everybody at once?** A security setting
  of the website was changed on the server. Each person signs in with a backup code or asks for
  help on the sign-in page, and sets the app up again. Passkeys go on working.
- **`/cbx-admin` shows "page not found"?** Your developer chose another address for the back
  office, or CBX is not installed on this website yet.

For developers → `docs/platform/laravel/com_configbox_laravel_platform_guide.md`
