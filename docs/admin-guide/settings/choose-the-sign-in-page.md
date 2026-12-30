---
sidebar_position: 5
sidebar_label: Choose where customers sign in
description: The setting "Sign-in page" - ConfigBox's own sign-in page or the website's - and what customers see on it.
---

# Choose where customers sign in

> **Audience:** store admins · **Scope:** Settings > Customer sign-in · **Last reviewed:** 2026-12-13

**What this does** — Decides which page customers sign in on: **ConfigBox's own sign-in page** or
**the website's own** (Joomla's login page, WordPress's wp-login, Magento's customer login). Every
"Log in" link of the store, every page that asks for a sign-in (the partner area, the customer
area, the quote and order pages, the account page) and the account control in the top bar follow
it - and they all bring the customer back to the page they came from.

On **Laravel** and **Symfony**, customers always sign in on ConfigBox's page, whatever the setting says: CBX knows no other
sign-in page of the application. Staff sign in on a page of their own
([CBX on Laravel](../getting-started/platform/cbx-on-laravel.md),
[CBX on Symfony](../getting-started/platform/cbx-on-symfony.md)).

On **WordPress**, the back office always signs in on WordPress's own form: a visitor who opens
`/wp-admin/` or `wp-login.php` gets it in either setting. Administrators and other staff then land
in wp-admin; a customer who signs in there lands in the shop. The **Register** link of WordPress's
own form always leads to ConfigBox's way to a customer account, whatever the setting says.

Open **Settings**, unfold **Customer sign-in** and pick the **Sign-in page**. Press **Save**.

![Settings > Customer sign-in](./img/settings-sign-in.webp)

## ConfigBox's sign-in page

![ConfigBox's sign-in page](./img/sign-in-page.webp)

- Customers sign in with their **e-mail address**. Accounts made through the store use the address
  as username; an older website account whose username differs gets in with that username too,
  though the page only asks for the address.
- Signing in here **signs in to the website as well** - the customer is signed in everywhere, and
  **Log out** ends both.
- Somebody who is signed in already sees who they are, **Log out**, and links to their pages
  (partner area, customer area or account).
- **New here?** offers the ways to an account your store has switched on: **Become a sales
  partner** (while sales partners are on) and **Open a customer account** (the company account
  request where company accounts are on request, otherwise the registration).
- **Forgot your password?** sends a code by e-mail; with it the customer sets a new password and
  is signed in.
- **Keep me signed in** where the website supports it (Joomla: the plugin "Authentication -
  Cookie" must be enabled).

On Joomla, with this setting the website's own login page leads here too: a menu item that only
registered users may open, and any other link to Joomla's login, take the visitor to ConfigBox's
page instead - and back after signing in.

## Signing in halfway through

Where an action needs a signed-in customer - **Add to a quote** on the configurator, or a page whose
session ran out - the same sign-in card opens **on top of the page**. After signing in the action
carries on by itself, with the configuration as it was. This happens with either setting.

## The website's own sign-in page

Customers sign in on the website software's page. Choose this when your website already has a
sign-in page you want everybody to use (a membership plugin, single sign-on). ConfigBox still knows
who is signed in, and ConfigBox's page keeps working at its own address.

## Defaults

New stores, and stores on Joomla and WordPress that update, start with **ConfigBox's sign-in page**
(their partner and customer areas already led there). Stores on Magento that update keep
**the website's own**, which their areas used.
