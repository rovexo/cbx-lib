---
sidebar_position: 7
sidebar_label: CBX on Symfony
description: What is different when your CBX store is part of a Symfony application — signing in, the back office around the CBX menu, and where the shop is on your website.
---

# Run CBX on a Symfony site

> **Audience:** store admins whose website is a Symfony application · **Scope:** the few things that work differently on Symfony · **Last reviewed:** 2026-12-29

**What this does** — Shows you where you sign in, what the back office around the CBX menu
offers, and where the shop is on your website. Everything else in this guide — products, rules,
pricing, commerce, orders — works exactly the same as on Joomla or WordPress, so this is the only
Symfony-specific article you need.

A Symfony website is built by a developer, and CBX is one part of it. Installing and updating CBX,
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

   ![The sign-in page of the CBX back office on a Symfony site](../img/symfony-admin-login.webp)

2. Enter your e-mail address and your password and click **Sign in**. If your account has a second
   sign-in step, the page **Confirm it is you** asks for the code from your authenticator app, a
   backup code or your passkey. With a passkey you can also click **Sign in with a passkey** and
   leave the password out.
3. You land on the CBX **Dashboard**.

   ![The CBX back office on a Symfony site, with the menu in the side bar](../img/symfony-back-office.webp)

The back office has two parts around every CBX screen:

- **The side bar** on the left shows your store's name and the CBX menu (Products, Commerce,
  Settings and the rest). **Toggle Menu** at its top folds it to a narrow strip; your browser
  remembers the choice. On a phone, tap **Menu** at the top of the page.
- **The top bar** has a button with your store's name, which opens your shop in a new tab, and a
  menu under your own name with **Sign-in security** and **Sign out**. On a phone the button has no
  room, and the menu has **View shop** instead.

From here on, the screens are identical to every other CBX store — when an article in this guide
says "go to **Products**" or "open **Settings**", it means this CBX menu.

## Look after your own sign-in

Open the menu under your name and choose **Sign-in security**. The page shows how your account is
protected — **Password only**, **Second step on** or **Passkey on** — and lets you change your
password, add an authenticator app, make backup codes and add passkeys. It is part of the back
office: you do not need a customer account in the shop for it.

![The page Sign-in security in the back office, with the menu under the name open](../img/symfony-sign-in-security.webp)

If you lose your device and your backup codes, sign in with your password and choose
**I have none of these any more** on the page that asks for the code. An administrator then resets
your sign-in under **Permissions → People**. See
[Decide who may do what](../../settings/decide-who-may-do-what.md).

## How CBX appears on your site

- **The shop has one address.** It is your website's address followed by `/shop`, unless your
  developer chose another one. Product lists, products, the configurator, the cart, the checkout
  and the customer's account are all below it, each with an address made of words, such as
  `/shop/belt-conveyor`. You create the lists and products in the CBX menu and the pages follow.
- **A second language has its code in front:** `/de/shop`. Which languages the website has is
  set by your developer. The texts of your products you translate yourself in the CBX edit
  screens — the flag icons next to translatable fields.
- **CBX adds nothing to your website's menus.** A link from your home page or your main menu to
  the shop, to a product or to the customer's account is put there by your developer. To hand
  over an address, open the page in the shop and copy it from the browser.
- **The design around the shop is your website's own.** CBX's pages are shown inside your
  website's layout, with its header and footer.

![A product page of the shop inside the website's own layout: the website's header, menu and breadcrumb around CBX's product](../img/symfony-shop-page.webp)

The picture is from a demo store: header, menu, search and breadcrumb belong to the website, the
product with its pictures, price and buttons comes from CBX.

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
- **The private folders need no extra rule.** On Symfony, invoices, credit notes and the store's
  own files are kept outside the part of the website a browser can reach, whichever web server
  you use.
- **The recurring jobs need one line on the server.** Reminders, clean-ups and the other
  scheduled work run when your developer or hosting company has set up the one command that
  starts them every minute. See
  [Schedule the recurring scripts](../schedule-the-recurring-scripts.md).
- **Updates are installed by your developer,** with the website's own deployment, not from a
  screen in the back office. See [Update CBX](../update-cbx.md).
- **Light or dark** follows your browser's or your device's setting.

## Troubleshooting

- **The sign-in page says your e-mail address or password is wrong, but the same sign-in works in
  the shop?** Your account has no role for the back office. Ask an administrator to give you one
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

For developers → `docs/platform/symfony/com_configbox_symfony_platform_guide.md`, the overview, and
beside it in the same folder: `com_configbox_symfony_quickstart.md` (installing),
`com_configbox_symfony_configuration.md` (every setting), `com_configbox_symfony_deployment.md`
(production and updates), `com_configbox_symfony_extending.md` (changing CBX from the application)
and `com_configbox_symfony_troubleshooting.md` (when something does not work)
