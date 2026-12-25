---
sidebar_label: Fill a demo store
sidebar_position: 9
description: Fill a test or demo store with the CBX example data - products, sales partners, customers, quotes and orders - and what the data contains. Development checkouts only; release packages do not include it.
---

# Fill a demo store with example data

> **Audience:** whoever sets up a test, training or demo store · **Scope:** the CBX example data
> (development checkouts only) · **Last reviewed:** 2026-12-15

CBX has a complete example store, **Fjordholm** - a made-up maker of workshop furniture in
Linz, Austria. One command fills an empty test store with it, so you can try every screen with
realistic records instead of building them first. The same example store exists on Joomla,
WordPress and Magento.

:::info Not in the release packages
The example data is part of the CBX development checkout (the component's source repository), not
of the installation packages you download: from version 4.0.1 on they leave it out. On a store
installed from a package the command below answers "Sample data isn't part of release packages;
it's available in development checkouts" and changes nothing.
:::

:::warning Never on your live store
The example data is hundreds of made-up quotes, orders and customers. CBX refuses to load it unless
the site is marked as a test or demo site, and always refuses when Commerce is live.
:::

## What you get

| | |
|---|---|
| **Store details** | Fjordholm's name, address, VAT ID, bank details and logo - what every e-mail and PDF prints |
| **Products** | 21 products with pictures and texts in English and German: the configurable workbench, tool cabinet, shelving, conference table, sign plate, a workshop range (desk, stool, vice, work light, tool case), three products to measure in 3D (pergola, fitted wardrobe, spiral staircase) and the Challenge Lab products |
| **Currencies** | Euro, plus Swiss francs, US dollars and pounds sterling where your store does not have them yet |
| **Sales partners** | 11 partners across Europe, the USA and Canada, each with their sales territory, people who sign in, customers of their own and their own commission or overage |
| **Regional sales managers** | 4: DACH, Western Europe, Nordics and Benelux, North America |
| **Customers** | 7 companies that buy directly (Austria, Germany, France, Switzerland, the USA - so every way a document is taxed appears) and 5 private customers |
| **Quotes and orders** | the last three months: quotes in every state (draft, waiting for prices, sent, accepted, ordered, declined, sent back, expired), orders paid and unpaid, shipped and cancelled, in four currencies, with discounts, your own prices and partner prices |
| **More** | two years of order history for the dashboard, waiting partner applications, invitations, assistant activity |

Every person in the example store is a real user account of your website with a password nobody
knows. To sign in as one of them, use **Forgot your password?** with their address - the e-mails go
to your test mail system. All addresses end in `.example`, so nothing reaches a real mailbox.

## Load it

Your site's administrator runs one command on the server, in the site's folder:

| Platform | Command |
|---|---|
| Joomla | `CB_SAMPLE_DATA=1 php cli/joomla.php configbox:sampledata:seed --report` |
| WordPress | `CB_SAMPLE_DATA=1 wp configbox sampledata-seed --report` |
| Magento | `CB_SAMPLE_DATA=1 bin/magento configbox:sampledata:seed --report` |

`CB_SAMPLE_DATA=1` marks the site as a demo site for this command. On a marked site the example
store's details and logo replace your store's own; everything else you entered stays.

Add `--dry-run` to see what it would do without changing anything. Running it again is safe: it
finds every record it made before and only adds what is missing.

## Good to know

- Records you changed while trying things out stay changed. To get the original quotes and orders
  back, run the command with `--section=documents --reset`.
- Where Magento handles checkout, an order is only real as a Magento order: the example orders are
  placed as Magento orders where the Magento connection can do that, and left out otherwise (the
  quotes are loaded either way; the command says what it left out).
- The technical reference - every option, the records in detail, how to add to the set - is
  `docs/testing/sample-data.md`.
