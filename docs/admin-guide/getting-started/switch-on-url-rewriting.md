---
sidebar_label: Switch on URL rewriting
sidebar_position: 10
description: Why CBX needs the website's readable addresses switched on, how the dashboard tells you, and how to switch them on in Joomla, WordPress and Magento, and why Laravel and Symfony need no switch.
---

# Switch on URL rewriting

> **Audience:** store owners and whoever administers the website and its server · **Scope:** the
> website setting that readable addresses need · **Last reviewed:** 2026-12-29

Several parts of CBX are reached at addresses that start with `/cbx-api/` on your website:

- **purchasing systems** - the PunchOut addresses you give a customer's SAP Ariba, Coupa or similar system,
  and the address their purchase orders arrive at;
- **the AI advisor** beside the configurator;
- **your customers' AI agents** - the address they connect to and the sign-in they go through;
- **the API** your developers or other systems use.

These addresses only work when the website's **URL rewriting** is switched on - the setting that
gives pages readable addresses instead of `index.php?...`. When it is off, every one of them answers
"page not found", and nothing in CBX can tell the caller why.

## How CBX tells you

The **dashboard's Health card** shows *URL rewriting is switched off* when it finds the problem, and
so does the **Purchasing systems** step of the setup assistant, where the addresses for purchasing
systems are set up. CBX checks by asking your own website for `/cbx-api/` - if the answer does not
come from CBX, the addresses do not reach the shop, whatever the settings say. Where the website
cannot reach itself (some firewalls do not allow it), CBX goes by the website's setting instead.

Once it is fixed, the warning is gone the next time you open the dashboard.

## Joomla

1. Open **System > Global Configuration**, tab **Site**, section **SEO**.
2. Set **Search Engine Friendly URLs** to **Yes** and **Use URL Rewriting** to **Yes**. Save.
3. The web server needs its part too:
   - **Apache:** rename the file `htaccess.txt` in the website's main folder to `.htaccess`.
   - **nginx:** the site needs Joomla's `try_files $uri $uri/ /index.php?$args;` rule - ask whoever
     runs the server.

## WordPress

1. Open **Settings > Permalinks**.
2. Choose any structure except **Plain** - **Post name** is the usual choice. Save. CBX keeps your
   choice. If you choose **Plain**, it changes to **Post name**, because product addresses need it.
3. On **nginx** the site also needs WordPress's `try_files $uri $uri/ /index.php?$args;` rule. On
   Apache, WordPress writes its `.htaccess` itself when you save.

## Magento

1. Open **Stores > Configuration > General > Web > Search Engine Optimization**.
2. Set **Use Web Server Rewrites** to **Yes**. Save, then flush the cache under **System > Cache
   Management**.
3. The web server needs Magento's rewrite rules: the `.htaccess` that ships with Magento on Apache,
   or the rules of Magento's `nginx.conf.sample` on nginx.

## Laravel

There is no switch. A Laravel application answers every address through its own front controller, so
`/cbx-api/` works as soon as the website does. The web server needs Laravel's usual rule and nothing
for CBX: the `.htaccess` that ships in Laravel's `public` folder on Apache, or
`try_files $uri $uri/ /index.php?$query_string;` on nginx.

## Symfony

There is no switch. A Symfony application answers every address through its own front controller, so
`/cbx-api/` works as soon as the website does. The web server needs Symfony's usual rule and nothing
for CBX: the `.htaccess` of the package `symfony/apache-pack` on Apache, or
`try_files $uri /index.php$is_args$args;` on nginx.

## nginx: the addresses under `/.well-known/`

On every platform: many nginx configurations refuse all addresses that begin with a dot
(`location ~ /\. { deny all; }`). That rule also catches `/.well-known/`, where AI agents and other
programs read how to sign in at your shop. Give these addresses a block of their own before it,
`location ^~ /.well-known/ { … }`, with the same `try_files` rule as the block for the website's other
addresses.

## Still not working?

If the setting is on and the dashboard still shows the warning, the web server does not pass the
addresses on - usually the `.htaccess` file is missing or the server ignores it, or the nginx rule
is missing. Open `https://your-shop.example/cbx-api/` in a browser: CBX answers with a short text
that starts with `{"type":` - anything else, such as your website's "page not found" page, means the
server has to be set up as above.
