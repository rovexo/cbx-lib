---
sidebar_position: 11
sidebar_label: Update CBX
description: Update CBX to a newer version on Joomla, WordPress or Magento 2 - backup, download, install, check.
---

# Update CBX

> **Audience:** whoever looks after the website · **Scope:** moving to a newer version of CBX 4 · **Last reviewed:** 2026-12-19

**What this does** — Installs a newer version of CBX over the one you have. Your products, prices,
orders, settings and your own customizations stay. The **Dashboard** tells you when a newer version is out.

> **Coming from ConfigBox 3? Your entire catalogue comes along.** Products, pages, questions, answers, rules,
> calculations, prices, pictures and translations are all migrated automatically during the update, and your customers and
> orders stay. You do not rebuild anything. Only the settings of the ShapeDiver 3D viewer and entries of the old
> **Options** list that no question used are left behind. If your store has custom code, your developer should read
> [Migrating to 4.0](../../migration-to-cb4/README.md) first.

## Before you start

1. **Make a backup** of the website's files and of its database, and make sure you know how to restore it.
2. **Read the [changelog](https://www.cbx-configurator.com/en/changelog).** If your store has its own
   customizations, your developer should also read the
   [breaking changes](https://www.cbx-configurator.com/en/breaking-changes).
3. **Try the update on a test site first** if your store takes orders.

## Update on Joomla

1. Download the new package from your account on the [CBX website](https://www.cbx-configurator.com),
   under **Downloads**.
2. In the Joomla administrator go to **System → Install → Extensions** and upload it, the same way as at the
   first installation. Do **not** uninstall the old version first.
3. Open **Components → CBX**.

Joomla's own list of updates does not show new versions of CBX.

## Update on WordPress

1. Download the new package from your account on the CBX website, under **Downloads**.
2. Go to **Plugins → Add New Plugin → Upload Plugin**, choose the file and click **Install Now**.
3. WordPress says that the plugin is already installed. Choose to replace the current version with the
   uploaded one.
4. Open **CBX**.

**Never delete the plugin to update it.** Deleting it on the **Plugins** screen also deletes all CBX data:
products, customers and orders.

## Update on Magento 2

In the root folder of the Magento installation, a developer runs:

```bash
bin/magento maintenance:enable
composer update rovexo/cbx-magento rovexo/cbx-lib
bin/magento setup:upgrade
bin/magento configbox:search-index
bin/magento cache:flush
bin/magento maintenance:disable
```

- **Maintenance mode** keeps visitors out until `setup:upgrade` has run. On Magento, CBX brings its database up to
  date only in `setup:upgrade`, never on a page view, so until then the new files would work with the old database.
- **Name both packages.** A new module needs a matching engine; with the module alone, Composer may keep the old
  engine without a word.
- **In production mode**, deploy the store after `setup:upgrade`, as after any module update
  (`setup:di:compile` and `setup:static-content:deploy`), then flush the cache and end maintenance mode.
- If the store uses Varnish or a CDN, empty its page cache too.

## Check that it worked

1. Open the CBX **Dashboard**. CBX brings its database up to date by itself the first time it runs (on
   Magento in `setup:upgrade`). If a step failed, the dashboard says so.
2. Open a product in your store, configure it and check the price.
3. Put it into the cart and go through to the last step of the checkout.

## If something goes wrong

- **The dashboard reports a failed update** — CBX stops at the failed step and does not try the later ones.
  Give the message to your developer; the
  [command line reference](../../technical/com_configbox_cli_commands.md) describes `configbox:migrate`
  and `configbox:migrate:unblock`.
- **Pages look wrong after the update** — empty the caches of your website and reload the page without your
  browser's cache. If a page is customized, your developer should compare its template with the new one.
- **The store does not work at all** — restore the backup, then look for the cause on a test site.
